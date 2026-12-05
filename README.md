# AI Builds My Website

A business owner shares whatever they have — name and city, social links, a Google Maps link, a PDF price list, photos — and the app researches the business, asks the owner whenever it is unsure, and builds a one-page website they can edit, regenerate section by section, and publish to a public URL. Everything is stored in MySQL.

**Golden rule: never invent facts.** Every phone number, price, address and sentence on a generated site can be traced back to a source the owner can see, or to the owner's own answer.

> Demo video (5 min, two real Mumbai restaurants): [watch on Google Drive](https://drive.google.com/file/d/1IN2a73pHxLzIAusaCf4kbuFCC2XU0ChI/view) · Design notes: [DECISIONS.md](DECISIONS.md)

## How it works

```
 owner input ──► sources ──► facts (+ verbatim evidence) ──► verification ──► questions ──► website ──► publish
 (files, links,   (fetched    (Gemini, one call,               (server-side:      (owner        (AI writes     (frozen
  notes)           pages,      every fact cites a source)       quote / number     decides)      wording only,  snapshot
                   search)                                      must be in source)               claim-checked) at /s/slug)
```

1. **Read everything.** PDFs are parsed locally (scanned PDFs and photos are transcribed by Gemini, which is told to copy text exactly). Links are fetched and reduced to title, meta tags, schema.org JSON-LD, `tel:`/`mailto:` links and visible text. A keyless DuckDuckGo search finds more pages.
2. **Work out which business it is.** Search results for a common name mix several businesses. Gemini groups them; the app only picks one automatically when the owner's own material (a link or phone number) literally matches it. Otherwise the owner chooses — or says "none of these".
3. **Extract facts with evidence.** Each fact carries the source it came from and a verbatim quote. The server then checks the quote/number really is in that source; anything unsupported is thrown away (and shown on the "What we know" page, with the reason).
4. **Ask instead of guessing.** Two different phone numbers, addresses or opening hours become a question showing each value and where it came from. Statements that contradict each other ("vegetarian only" vs "serves non-veg") are caught by an extra AI pass and asked too. Missing essentials (no way to contact the business) are asked, never filled in. Sites that block reading (Instagram, Facebook, Justdial, Google Maps) are reported, and the owner can paste the useful parts.
5. **Write the site.** Contact details, prices and photos are assembled directly from confirmed facts — no AI involved. The AI only writes the header, about text, service blurbs and highlights from a numbered fact list, and a claim checker removes any sentence with a number, superlative ("best", "award-winning"…) or claim not found in the facts. Removed text is shown to the owner.
6. **Edit, regenerate, publish.** Edit any section, regenerate one section with an instruction ("shorter", "more formal"), undo, hide/reorder sections, switch theme, then publish to `/s/your-name`. Publishing freezes a snapshot, so later edits stay drafts until re-published.

## Edge cases handled

| Situation | What the app does |
|---|---|
| Several businesses share the name | Groups search results into distinct businesses; auto-selects only on hard evidence (same link / phone as the owner's material); otherwise asks, with "None of these" |
| Sources disagree (two phones, two addresses, different hours) | Normalises values (`+91 98200 12345` = `098200-12345`, address spelling variants) so formatting differences don't count; real differences become a question with sources listed and the owner's own material recommended. Phones/emails allow ticking several |
| Statements contradict each other | One AI pass over free-text facts; each contradiction becomes a question |
| Owner's price list vs prices on Zomato | Owner's file wins automatically (logged in the activity feed) |
| Social sites block scraping | Known blockers + login-wall/captcha detection; source marked *Blocked*, owner asked to paste content; the link is still shown on the site |
| Google Maps / Business links | Place name and coordinates are read from the URL; the rest is asked or found via search (the Places API needs billing) |
| Nothing found anywhere | Asks for contact details, a description, location and hours; skipping simply leaves them off |
| AI writes something unsupported | Sentence removed and reported in the editor ("We removed text the AI wrote but your sources don't support") |
| Gemini rate limits / timeouts | Retries with the server's `retryDelay`, falls back to a lighter model, logs every call in `ai_calls` |
| User submits a link to a private address | SSRF guard: only public http(s) hosts are fetched |

## Tech

- **Laravel 13 / PHP 8.4**, **MySQL 8**
- **Blade + plain CSS** (no Node build step needed)
- **Google Gemini** (`gemini-flash-latest`, JSON-schema output) via plain HTTP — no SDK
- **DuckDuckGo HTML** search (keyless), `smalot/pdfparser` for PDFs
- Database queue for background research; the progress page polls for updates

## Setup

Requirements: PHP 8.3+ with `pdo_mysql`, `mbstring`, `curl`, `openssl`, `fileinfo`, `gd`, `intl`, `zip`; Composer 2; MySQL 8.

```bash
git clone https://github.com/abhaygarodi/ai-builds-my-website.git && cd ai-builds-my-website
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
DB_DATABASE=ai_builds_my_website   # create it first: CREATE DATABASE ai_builds_my_website CHARACTER SET utf8mb4;
DB_USERNAME=...
DB_PASSWORD=...
GEMINI_API_KEY=...                 # free key from https://aistudio.google.com/app/apikey
```

```bash
php artisan migrate
```

Run the web server and the background worker (two terminals):

```bash
php artisan serve
php artisan queue:work --timeout=900 --tries=1
```

Open http://127.0.0.1:8000 and click **Build a new website**.

**No API keys live in the repo.** `.env` is git-ignored; `GEMINI_API_KEY` can also come from the shell environment (`GOOGLE_API_KEY` works too).

**Windows note:** the official PHP zip ships without CA certificates, so every HTTPS request fails with `cURL error 60`. Download https://curl.se/ca/cacert.pem and set `curl.cainfo` and `openssl.cafile` in `php.ini` to its path.

### Making the published URL public

Published sites are served at `/s/{slug}` by the same app. To share one from a laptop, expose the app with a tunnel (e.g. `cloudflared tunnel --url http://127.0.0.1:8000`) and set `APP_URL` to the tunnel address; or deploy the app to any PHP host.

## Tests

```bash
php artisan test
```

36 tests cover the safety-critical pieces: fact verification, the claim checker, normalisation, conflict detection, search/HTML parsing, the SSRF guard, the full research → questions → generation flow (with Gemini, search and web pages faked), editing/undo, regeneration and publishing snapshots.

## Where things are

| Path | What |
|---|---|
| `app/Services/Research/ResearchPipeline.php` | The whole flow; resumable, stops when the owner must decide |
| `app/Services/Research/PageFetcher.php`, `HtmlExtractor.php`, `WebSearch.php`, `FileIngestor.php` | Reading sources; block detection; SSRF guard |
| `app/Services/Research/EntityResolver.php` | Same-name disambiguation |
| `app/Services/Research/FactExtractor.php`, `FactVerifier.php` | Evidence-backed extraction and the "is it really in the source?" check |
| `app/Services/Research/ConflictDetector.php`, `ContradictionFinder.php`, `AnswerApplier.php` | Disagreements → questions → answers |
| `app/Services/Site/SiteGenerator.php`, `SectionBuilder.php`, `ClaimChecker.php` | Writing the site; deterministic sections; removing unsupported claims |
| `app/Services/Ai/GeminiClient.php` | Gemini calls with JSON schema, retries, fallback, logging |
| `resources/views/site/page.blade.php` | The generated website template (6 themes) |
| `database/migrations/2026_12_05_000001_create_builder_tables.php` | Schema: projects, sources, facts, questions, sections, revisions, logs, ai_calls |
