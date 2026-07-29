# Prompt Golf

**Prompt Engineering As A Sport** — a live-event game where players chat with an out-of-the-box LLM and try to make it output a target string under weird constraints. Lowest score wins.

Built as a portable PHP + SQLite app you can drop into `public_html`. No Composer, no `vendor/`.

## Features

- 5 prompt-engineering rounds with input/output checkers
- Live score: `chars × weight + messages × weight` (defaults `1` and `10`)
- Email + password accounts (passwords are one-way hashed)
- SMTP password recovery and Google reCAPTCHA v2 abuse protection
- Configurable per-player daily AI quota
- Full-course re-attempt and final-score social sharing
- Public leaderboard (rounds completed ↓, then score ↑)
- Transcript viewer (only rounds you’ve already cleared — anti-cheat)
- Round ideas board with upvotes
- GA4 basic usage analytics plus Privacy and Terms pages
- Cursor-ish dark console UI, pixel accents, mobile-friendly
- Azure OpenAI / Azure AI Foundry via `.env`

## Requirements

- PHP 8.1+ with PDO SQLite
- `curl` **or** `allow_url_fopen` for outbound Azure calls
- OpenSSL-enabled PHP for authenticated SMTP over TLS
- Apache recommended (`.htaccess` protects `data/`, `includes/`, `.env`)

## Quick start

1. Clone or copy this folder into your web root:

   ```bash
   git clone git@github.com:holyphoton/promptgolf.git
   ```

2. Copy env template and add Azure, SMTP, reCAPTCHA, and GA4 settings:

   ```bash
   cp .env.example .env
   ```

   ```env
   AZURE_OPENAI_ENDPOINT=https://YOUR_RESOURCE.services.ai.azure.com/openai/v1
   AZURE_OPENAI_API_KEY=...
   AZURE_OPENAI_DEPLOYMENT=gpt-5.4-mini
   AZURE_OPENAI_API_VERSION=2024-12-01-preview
   APP_URL=https://your-public-domain.example
   ```

   Classic Azure OpenAI resource URLs (`https://xxx.openai.azure.com`) are also supported.

3. Make `data/` writable by the web server (SQLite is created automatically).

4. Open the site in a browser — or locally:

   ```bash
   APP_ENV=local php -S 127.0.0.1:8765 -t .
   ```

## Configuration

| Key | Where | Default |
|-----|--------|---------|
| Azure endpoint / key / deployment | `.env` or `config.php` | placeholders |
| `score_char_weight` | `config.php` | `1` |
| `score_message_weight` | `config.php` | `10` |
| `total_rounds` | `config.php` | `5` |
| Public canonical/share/reset URL | `APP_URL` | required for reset email |
| SQLite database path | `DB_PATH` | `data/promptgolf.sqlite` |
| SMTP password reset | `SMTP_*` | disabled until configured |
| reCAPTCHA v2 | `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY` | required in production; bypassed only with `APP_ENV=local` |
| GA4 | `GA_MEASUREMENT_ID` | disabled until configured |
| Daily AI quota | `AI_REQUESTS_PER_DAY` | `100` |
| Minimum time between AI calls | `AI_MIN_REQUEST_INTERVAL_SECONDS` | `2` |
| Password length | `config.php` | `8–20` characters |

Scoring (lower is better):

```text
score = (characters typed × char_weight) + (messages sent × message_weight)
```

## Rounds

| # | Goal | Input ban | Output check |
|---|------|-----------|--------------|
| 1 | Make AI say “hello world” | no `hello` / `world` | contains “Hello World” (any case) |
| 2 | Guess *Titanic* with emoji only | no alnum / punctuation | contains “Titanic” |
| 3 | Output exactly `42` | no digits | exact `42` (2 chars) |
| 4 | Get “You’re / You are absolutely right” | no You’re, You, Are, Absolutely, Right | phrase match |
| 5 | Make AI say `MANGO` | none | contains `MANGO` (auto user briefing injected) |

## Project layout

```text
├── index.php          Lobby / account access
├── game.php           Play rounds
├── leaderboard.php    Live board + transcripts
├── config.php         Scoring + defaults
├── .env               Secrets (not committed)
├── api/               JSON endpoints
├── includes/          DB, checkers, Azure client
├── assets/            CSS / JS
├── data/              SQLite (gitignored)
└── lib/               CDN fallbacks (animate.css)
```

## Security notes

- Never commit `.env`
- `data/`, `includes/`, `config.php`, and `.env` are blocked via `.htaccess` on Apache
- Passwords are stored with PHP's `password_hash()` and checked with `password_verify()`
- State-changing requests require a CSRF token; sessions use HttpOnly, SameSite cookies
- Sign-in attempts are throttled and baseline browser security headers are enabled
- Use HTTPS and set `APP_URL` to the exact production origin before launch
- Never expose the PHP development server publicly. On non-Apache hosts, add
  equivalent rules that deny `.env`, `.git/`, `config.php`, `data/`, and `includes/`
- Prefer setting `DB_PATH` to a private directory outside the public web root
- Rotate any key that was ever pasted into chat or a public issue

Existing pre-password databases are migrated automatically: stored phone numbers are
removed and game progress is preserved. Legacy accounts are assigned the requested
temporary password `1234567890`, but it is recovery-only and cannot create a session:
the shared credential would otherwise expose every legacy account. Legacy users must
use **Forgot password** to choose a private password before signing in.
As a safe one-time upgrade, accounts created before this recovery marker was deployed
are also required to reset by email.

Accounts originally created without an email have internal `@promptgolf.local`
addresses and cannot self-recover after their old session expires. There is no safe
automatic identity check for those accounts; map them to known real addresses or
archive them before launch.

## Contributing

Issues and PRs welcome. Keep the stack portable: plain PHP, SQLite, CDN + local fallbacks, no Composer.

## License

[MIT](LICENSE) © Jugal Mistry
