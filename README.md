# Prompt Golf

**Prompt Engineering As A Sport** — a live-event game where players chat with an out-of-the-box LLM and try to make it output a target string under weird constraints. Lowest score wins.

Built as a portable PHP + SQLite app you can drop into `public_html`. No Composer, no `vendor/`.

## Features

- 5 prompt-engineering rounds with input/output checkers
- Live score: `chars × weight + messages × weight` (defaults `1` and `10`)
- Public leaderboard (rounds completed ↓, then score ↑)
- Transcript viewer (only rounds you’ve already cleared — anti-cheat)
- Round ideas board with upvotes
- Cursor-ish dark console UI, pixel accents, mobile-friendly
- Azure OpenAI / Azure AI Foundry via `.env`

## Requirements

- PHP 8.1+ with PDO SQLite
- `curl` **or** `allow_url_fopen` for outbound Azure calls
- Apache recommended (`.htaccess` protects `data/`, `includes/`, `.env`)

## Quick start

1. Clone or copy this folder into your web root:

   ```bash
   git clone git@github.com:holyphoton/promptgolf.git
   ```

2. Copy env template and add your Azure credentials:

   ```bash
   cp .env.example .env
   ```

   ```env
   AZURE_OPENAI_ENDPOINT=https://YOUR_RESOURCE.services.ai.azure.com/openai/v1
   AZURE_OPENAI_API_KEY=...
   AZURE_OPENAI_DEPLOYMENT=gpt-5.4-mini
   AZURE_OPENAI_API_VERSION=2024-12-01-preview
   ```

   Classic Azure OpenAI resource URLs (`https://xxx.openai.azure.com`) are also supported.

3. Make `data/` writable by the web server (SQLite is created automatically).

4. Open the site in a browser — or locally:

   ```bash
   php -S 127.0.0.1:8765 -t .
   ```

## Configuration

| Key | Where | Default |
|-----|--------|---------|
| Azure endpoint / key / deployment | `.env` or `config.php` | placeholders |
| `score_char_weight` | `config.php` | `1` |
| `score_message_weight` | `config.php` | `10` |
| `total_rounds` | `config.php` | `5` |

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
├── index.php          Lobby / signup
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
- Rotate any key that was ever pasted into chat or a public issue

## Contributing

Issues and PRs welcome. Keep the stack portable: plain PHP, SQLite, CDN + local fallbacks, no Composer.

## License

[MIT](LICENSE) © Jugal Mistry
