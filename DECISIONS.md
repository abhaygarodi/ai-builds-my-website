# Decisions

## The one idea everything hangs on

**The AI never writes from raw web pages. It writes from a list of confirmed facts, and every fact has a receipt.**

The flow is `sources → facts (with verbatim evidence) → verification → owner questions → website`. Language models are good at reading messy pages and good at wording, and bad at knowing when they are making things up. So the model is used for exactly those two jobs, and every place where it could invent something is checked by plain code or by the owner.

## Key choices

### 1. Facts carry evidence, and code checks the evidence
Extraction is one Gemini call over numbered sources (`[S12] …`). Each fact must name its source and quote it verbatim. `FactVerifier` then checks, without AI:
- phone numbers: the same 10 digits appear in the source (format-insensitive);
- emails / URLs: literally present;
- prices: the amount is in the source and the item name mostly is;
- hours: the times in the quote appear in the source;
- text: the quote really is in the source (normalised), and any number in the fact is too.

Rejected facts are kept (status `rejected` + reason) and shown on **What we know → Thrown away**. The tests feed it an invented "award-winning" highlight and a phone number that isn't on the page; both are rejected. In the live Cafe Madras and Gajalee runs every extracted fact passed, which is the normal case. The check is there for the times the model misquotes.

Live testing also caught a bug in the checker itself: comparison text was cut to 250 characters, so facts deep in a page were wrongly rejected. It's now covered by a test.

### 2. Exact sections are built without AI
Contact details, prices and photos are assembled straight from confirmed facts by `SectionBuilder`. The AI only writes headline, about, service blurbs and highlights — and gets only the fact list (contact fields stripped out).

### 3. A claim checker on everything the AI writes
`ClaimChecker` drops any sentence that contains a number, an email, or a "guarded" word (best, award, famous, authentic, fresh, years, trusted…) that is not in the facts, or whose meaningful words are mostly unsupported. The editor shows what was removed. This is deliberately conservative: a plain true site is better than a lively false one.

### 4. Same-name businesses: never auto-pick on name alone
Search results are grouped into distinct businesses by Gemini (branches at different addresses are different businesses). The app auto-selects **only** if the owner's material matches exactly one group — and that match is re-checked in code (same URL or same phone digits), not just taken from the model. Otherwise the owner picks, or chooses "none of these" and the site is built only from their own material. Tested live: "Gajalee, Mumbai" → 4 outlets → question.

### 5. Disagreements become questions, not averages
For single-value fields (phone, WhatsApp, email, address, hours, website, founding year) values are clustered after normalisation (`+91 98200 12345` = `098200-12345`; "King's Circle, 38 B" = "Kings Circle, 38B"), so only real differences are asked. Each option lists its sources; the owner's own material is pre-selected as "recommended". Phones and emails are multi-select because businesses often have several real numbers.

Free-text facts can contradict each other without having different "values". For Cafe Madras, Zomato says "Vegetarian only" while EazyDiner's page says it "serves both veg and non veg food". A separate cheap AI pass looks only for statements that cannot both be true; each becomes a question.

**Known gap:** extraction isn't exhaustive. In one Cafe Madras run the model didn't extract the EazyDiner line at all, so the contradiction was never compared, and the site says "Vegetarian only" (which is from a real source, but the disagreement wasn't surfaced). A targeted second pass for contradiction-prone attributes (veg/non-veg, delivery, timings, parking) is the next step.

### 6. Trust order: owner > owner's files > owner's links > web
Something the owner typed in the app beats everything and resolves conflicts silently. The owner's uploaded price list beats prices found online automatically — asking about every dish would be unbearable — and this is logged in the activity feed so it's never invisible.

### 7. Blocked sites are reported, never silently skipped
Instagram, Facebook, LinkedIn, X and Justdial refuse automated reading; detection uses a known list plus login-wall/captcha/empty-page heuristics. The source shows as **Blocked**, the owner gets a "paste the useful parts" box, and the pasted text goes through the same extraction + verification. The link itself is still used as a social link on the site. Google Maps links: the place name and coordinates are parsed from the URL; the Places API was not used because it needs billing.

### 8. Search: DuckDuckGo HTML instead of Gemini grounding
Gemini's built-in Google Search grounding returned `429 RESOURCE_EXHAUSTED` on the free tier during development, while normal calls worked. Keyless DuckDuckGo HTML search (with the lite endpoint as fallback) + fetching the top pages of the chosen business works without any key and keeps the evidence chain explicit (we know exactly which page each fact came from).

### 9. Gemini usage
`gemini-flash-latest` with `responseSchema` (structured JSON), `thinkingLevel: low` (cut per-call latency from 48–68 s to 8–30 s in testing), temperature 0 for extraction, retries honouring the API's `retryDelay`, fallback to `gemini-flash-lite-latest`, and every call logged in `ai_calls` (purpose, model, status, latency, tokens). A full research run is about 4–6 calls.

### 10. Background jobs + resumable pipeline
Research runs on the database queue; the progress page polls. `ResearchPipeline::run()` is idempotent — each step only processes what is still pending — so answering questions, adding more material or retrying after a network error simply runs it again. After the site exists, new research never overwrites it; the owner pulls new facts in per section ("Rebuild from facts").

### 11. Publishing = frozen snapshot
Publishing copies the enabled sections into `projects.published_snapshot`; `/s/{slug}` renders that. Draft edits never leak onto the live site until "Publish changes". Unpublishing keeps the slug reserved.

### 12. Small, boring frontend
Blade + one hand-written CSS file, no Node build step, so the app runs with only PHP + MySQL. Generated sites use one template with six fixed, contrast-checked themes; the AI picks a theme by business type and the owner can switch.

### 13. Safety basics
SSRF guard on user links (only public http(s) hosts; DNS resolved and private ranges refused). Uploads go to the private disk and are served through a route that checks they belong to the project. Only the owner's own photos are used — never images scraped from listing sites (copyright).

## What I cut

- **Accounts / auth.** Projects are addressed by unguessable UUIDs; fine for a demo, not for production.
- **Paid/OAuth data sources**: Google Places API, Instagram Graph API (needs the owner to connect their account), Justdial/Zomato APIs.
- **Headless browser** for JavaScript-only sites (Browsershot/Playwright) — plain HTTP covers most listing and small-business sites.
- **Multi-page sites, custom domains, blog, contact forms, analytics.**
- **DOCX/XLSX uploads** (PDF, images, TXT/CSV only).
- **Write-back from editor to facts**: if the owner edits the phone in the contact section, the facts table isn't updated (the owner's edit is trusted as-is).
- **Per-dish price questions**: price conflicts are resolved by trust order and logged instead.
- **Non-English sites.**

## What's next

1. Auth + multi-tenant ownership; rate limiting on research.
2. Owner-connected sources: Google Business Profile and Instagram via OAuth — the real fix for "social sites block scraping".
3. Replace the word-overlap claim checker with an entailment (NLI) model per sentence, keeping the current one as a fast pre-filter.
4. Headless fetching for JS-heavy pages; cache search/fetch results per business.
5. "What changed" re-research: re-check sources weekly and ask the owner about new disagreements (hours changed, new phone).
6. Static export of published sites to a CDN, custom domains, sitemap/OG images.
7. Hindi/Marathi copy, WhatsApp-first onboarding (owner forwards photos and voice notes).
