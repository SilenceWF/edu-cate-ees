# Reminders in the company Hub

[mon-o-lith](https://github.com/SilenceWF/mon-o-lith) is the company's intranet front page. When this link is on, it shows each person who has training
left: **"Security awareness training is due"**, with the end of the training cycle and a link here. When they finish, the notice goes away.

## What leaves this app

Only, for each person with training left: **email address, a title, the end date of the cycle (if set) and the link to this app**. No results, answers,
modules, policies or history. Training evidence stays here. The Hub keeps the notice only as long as this app says it is open (at most 14 days
after the last confirmation), and no record of it afterwards.

## Set it up

1. In the Hub: *Administration → Settings → Connected apps*, name it `Training`, **Connect**, and copy the secret (shown once).
2. Here: **Admin → Settings → Hub alerts**: the Hub's address, the same short id as in the Hub, the secret; tick **Send alerts**.
3. **Save and test**, then **Save and send now**. Both save what is typed before using it.

Refused? The connection's card in the Hub says why (wrong secret, switched off, clocks apart, unknown id). If it says nothing at all, the address
points to a different Hub or copy of it.

After that:

* every hour `php artisan hub:sync` (in the scheduler) sends the full list, so anyone who is done, left or was deactivated drops off;
* right after someone signs the policies, completes a module or takes the quiz (also in kiosk mode), their notice is updated at once. If the Hub is
  unreachable this is skipped quietly (training is never blocked) and the hourly run catches up.

Who is listed: active people with an email address and a training track who are not yet complete in the current cycle. People without an
address (kiosk-only workers) cannot be told this way.

## Security

Each call is signed (HMAC-SHA256 over the time and the content) with the secret, which is stored encrypted and never shown again. Use `https` for
the Hub's address. Manual sends, settings changes (never the secret) are recorded in the audit log. The call format is described in the Hub's
[docs/INTEGRATIONS.md](https://github.com/SilenceWF/mon-o-lith/blob/main/docs/INTEGRATIONS.md).
