# Test report (Phase 9)

**Date:** 19 December 2026
**Where:** live site https://hunario.com (VPS srv1910435, Ubuntu 26.04, aaPanel, Postfix + Dovecot + Rspamd)
**Code:** `main` at commit 5046d5d, plus this report
**Accounts used:** the live users Maqsoda (mailbox anabella@hunario.com) and Awais Raza (ali@hunario.com), opened by the admin with "Login as user", and the Gmail address 786deepdark@gmail.com. The admin signed in with two-factor login turned on.

## Summary

| Test | Result |
|---|---|
| Email sending (inside the server and to Gmail) | Passed |
| Email receiving (from another mailbox and from Gmail) | Passed |
| Reply (inside the server and from Gmail) | Passed |
| Attachment | Passed, the file arrived byte for byte |
| Multi-user | Passed, users cannot open each other's mail |
| Security | Passed after two fixes made during the test (below) |
| Performance | Passed |
| Automated tests | 208 passed, 5 skipped |

## 1. Email sending

| # | From → To | What was checked | Result |
|---|---|---|---|
| A | anabella@hunario.com → ali@hunario.com | Sent from the webmail with one attachment | Mail server answered `250 2.0.0 Ok: queued as 4jrq9l4pcPzkc`; delivered to the mailbox in 1.3 s (`relay=dovecot-lmtp, status=sent`) |
| B | anabella@hunario.com → 786deepdark@gmail.com | Sent from the webmail with one attachment | Queued as 4jrqB86F2Fzkc; Google accepted it in 3.5 s (`relay=gmail-smtp-in.l.google.com, status=sent (250 2.0.0 OK)`) |

In Gmail, email B arrived in the **Inbox** (not Spam), marked Important, with
"mailed-by: hunario.com", "signed-by: hunario.com" (DKIM) and "Standard
encryption (TLS)". Both emails were saved in the sender's Sent folder with their
attachment.

## 2. Email receiving

| From → To | Result |
|---|---|
| ali@hunario.com → anabella@hunario.com (reply to A) | In the Inbox within a minute, delivered in 0.65 s |
| 786deepdark@gmail.com → anabella@hunario.com (reply to B) | In the **Inbox** (not Spam) within about 20 seconds |

## 3. Reply

- Inside the server: Awais opened email A and pressed Reply. The form was filled
  with "Maqsoda" <anabella@hunario.com> and "Re: Phase 9 test A: …"; the reply
  arrived in Maqsoda's inbox with the earlier email quoted below it.
- From Gmail: the reply to email B arrived in Maqsoda's inbox. The webmail shows
  it with the original email quoted and groups the two as one conversation
  ("Conversation (2 emails)").

## 4. Attachment

File `phase9-attachment.txt`, 113 bytes, SHA-256
`dc4f6e6852596c9a4b1a04f1a7a31633e08eb79a63e12015218ebfefd3694434`.

- Downloaded from Awais's webmail: HTTP 200, `Content-Disposition: attachment;
  filename=phase9-attachment.txt`, 113 bytes, **same SHA-256**.
- Gmail showed the same file on email B ("Scanned by Gmail").

## 5. Multi-user

Signed in as Awais (mailbox 1), every address of Maqsoda's mailbox (2) answers
**404**: the inbox `/mail/2`, a message `/mail/2/message/1`, its attachment, the
compose page `/mail/2/compose`, and the mailbox settings `/email-accounts/2`.
The automated tests check the same for contacts, templates and campaigns.

## 6. Security

| Check | Result |
|---|---|
| Pages without login | User and admin pages, and the new Plans and two-factor pages, redirect to the login page |
| Login rate limit | 5 wrong passwords, then **429** (tested with a made-up address, no real account affected) |
| Two-factor login | The admin turned it on and signed in with the app code on the live site; wrong, reused and expired codes are refused (automated tests) |
| Files that must stay private | `/.env`, `/.git/config`, `/storage/logs/laravel.log`, `/composer.json`, `/vendor/autoload.php`, `/artisan`: all **404** |
| Cookies | Session and XSRF cookies are `secure`, the session cookie `httponly`, both `samesite=lax` |
| Settings | `APP_ENV=production`, `APP_DEBUG=false` |
| HSTS | `Strict-Transport-Security: max-age=31536000` |

**Found and fixed during the test** (commit 5046d5d, deployed and checked live):

1. `http://hunario.com/login` showed the login page over plain HTTP. Now plain
   HTTP answers **301** to the same address on https (308 for forms). The
   address comes from `APP_URL`, never from the request; `/.well-known/` stays on
   HTTP so the Let's Encrypt certificate can renew.
2. No protection against framing and content sniffing. Every page now sends
   `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`,
   `Referrer-Policy: strict-origin-when-cross-origin` and a `Permissions-Policy`
   that blocks camera, microphone, location and payment.

## 7. Performance

Measured from the office laptop over the internet, so the numbers include the
network.

- Login page, 60 requests with 10 at the same time: all 60 answered 200;
  average 0.49 s, median 0.46 s, 95% under 0.57 s, slowest 1.8 s (the first
  connections, including the TLS handshake).
- Signed-in pages, median of 3 loads each: dashboard 153 ms, webmail inbox
  196 ms, Sent 175 ms, open email 192 ms, compose 181 ms, contacts 148 ms,
  templates 132 ms, campaigns 149 ms, storage 166 ms, two-factor page 131 ms.
- Delivery times from the mail log: 0.65–1.3 s inside the server, 3.5 s to Gmail.

## 8. Automated tests

`php artisan test`: **208 passed, 5 skipped** (1494 assertions). The 5 skipped
tests need a local test mail server (GreenMail on 127.0.0.1:3993/3025); the live
webmail tests above cover the same IMAP and SMTP paths on the real server.

## Not covered by this round

- Other mail providers (Outlook/Hotmail, Yahoo): only Gmail was tested.
- Desktop or phone mail apps (Outlook, Thunderbird, iPhone Mail) over IMAP/SMTP.
- Large attachments near the 18 MB limit, and many users at once.
- A large campaign; campaigns were tested earlier with one contact.

## Still open on the server

- **VPS renewal:** the Hostinger plan ends on 19 December 2026.

Reverse DNS is set: Google, Cloudflare and Quad9 DNS all answer
`187.77.138.214 → mail.hunario.com`, and `mail.hunario.com` points back to
187.77.138.214. The admin dashboard no longer lists it as pending.

The test emails are left in the two mailboxes and in Gmail; they can be deleted
from the webmail at any time.
