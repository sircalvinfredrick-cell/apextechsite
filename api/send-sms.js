const crypto = require('crypto');

module.exports = async (req, res) => {
  const say = (code, note) => res.status(code).json({ note });
  if (req.method !== 'POST') return say(405, 'Use POST.');

  // trim() removes stray spaces or line breaks picked up when pasting
  const env = (name) => (process.env[name] || '').trim();
  const id = env('UGATEXT_CLIENT_ID');
  const secret = env('UGATEXT_CLIENT_SECRET');
  const pass = env('SMS_ADMIN_PASSWORD');
  const missing = ['UGATEXT_CLIENT_ID', 'UGATEXT_CLIENT_SECRET', 'SMS_ADMIN_PASSWORD'].filter((n) => !env(n));
  if (missing.length) return say(500, 'Missing in Vercel: ' + missing.join(', '));

  const { password = '', numbers = '', message = '', batch = '' } = req.body || {};
  const hash = (s) => crypto.createHash('sha256').update(String(s)).digest();
  if (!crypto.timingSafeEqual(hash(password), hash(pass))) {
    await new Promise((r) => setTimeout(r, 2000));
    return say(401, 'Wrong password.');
  }

  const list = [...new Set(String(numbers).split(/[,;\r\n]+/)
    .map((n) => n.replace(/\D/g, '').match(/^(?:256|0)?(7\d{8})$/))
    .filter(Boolean).map((m) => '+256' + m[1]))];
  const text = String(message).trim();
  if (!list.length || !text) return say(400, 'Add a message and at least one valid number.');
  if (list.length > 20) return say(400, 'Send at most 20 numbers at a time.');

  let sent = 0;
  for (const to of list) {
    try {
      const r = await fetch('https://ugatext.com/api/v1/sms/send', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Client-ID': id,
          'Client-Secret': secret,
          'Idempotency-Key': hash(batch + to + text).toString('hex'),
        },
        body: JSON.stringify({ to, sender_id: 'UGATEXT', message: text }),
        signal: AbortSignal.timeout(8000),
      });
      if (!r.ok) return say(502, `Accepted ${sent} of ${list.length}. Stopped at ${to}: HTTP ${r.status} ${await r.text()}`);
      sent++;
    } catch (e) {
      return say(502, `Accepted ${sent} of ${list.length}. Stopped at ${to}: ${e.message}`);
    }
  }
  say(200, `Accepted: ${sent} of ${list.length}`);
};
