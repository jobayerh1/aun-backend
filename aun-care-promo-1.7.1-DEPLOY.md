# AUN Care on the website — 1.7.1 deploy (2026-12-08)

Files (in this folder):

| Zip | Version | What changed |
|---|---|---|
| `aun-care-promo.zip` | 1.6.1 → **1.7.2** (1.7.2: every image URL carries `?ver=`, because Cloudflare kept serving the August animation images) | Google Play launch switch, phone-remote section, new app-page blocks, bilingual copy, app structured data, `/llms.txt`, animation with the remote scene. 1.7.1: once live there is **no APK at all** (the `?file=1` support link is gone) and the "installed from our website" answer sells the remote + repair quotes |
| `aun-help-center.zip` | 2.8.0 → **2.8.1** | "Remote control not working" + "Remote inside Netflix" answers mention the phone remote (Google TV models: Google TV's own phone remote) |

Both were tested by WordPress's own **Upload → Replace current with uploaded** on the bench
(from the current live versions), plus 151 automated checks (`wp-local\tests\test-aun-care-promo.php`).

---

## Part 1 — now (before Google publishes the app)

Nothing here sends anyone to Google Play yet. The launch switch stays **off**.

### 1. Upload both plugins
Plugins → Add New → Upload → choose the zip → **Replace current with uploaded**. Then WP Rocket → Clear cache.

What changes by itself, with no page edits:
- every `[aun_app_callout]` box and line on ~15 pages is now written in Bangla on `/bn/` pages
  (before, most showed English there) — wording on the English pages is unchanged except the
  "owner" box, which now mentions the phone remote;
- the 6 product pages' "Every AUN projector is backed by…" line gets one more sentence: A32 Pro,
  U002 Pro, A005, A004 Pro → "On this projector it also turns your phone into the remote."; A45 Pro,
  U001 Pro, U001 (Google TV) → how to use Google TV's phone remote. Other models: no change;
- the homepage/app-page animation gets the remote scene (24 s loop);
- the install bar says "Warranty, repairs & phone remote — free", in Bangla on `/bn/`, and its ×
  works on the first tap (WP Rocket delay fix);
- `/llms.txt` goes live; the app page's structured data adds the phone remote, screenshots,
  publisher, permissions, and drops nothing an editor added;
- a new `[aun_app_callout type="remote"]` variant is available.

### 2. `/aun-care-app/` page (UX Builder) — 7 small swaps

| # | Where | Replace | With |
|---|---|---|---|
| 1 | Hero text block | the sentence "Most brands sell you a box. **AUN Care** is the free Android app… English when you want it." (keep its `<p style=…>` wrapper) | `[aun_app_text key="hero"]` |
| 2 | Hero text block | the "Download the App" `<a>` **and** the commented-out PLAY BUTTON paragraph under it | `[aun_app_get context="hero"]` |
| 3 | "A Look Inside the App" | the Gallery/slider element (ids 9361,9360,…) | a Text element with `[aun_app_screens]` |
| 4 | after the "What You Can Do in the App" section | — (new) | a new Section (white, padding 50px) with a Text element `[aun_app_remote]` |
| 5 | "How to Get Started", first card | the whole "1. Download & Install" card HTML | `[aun_app_step1]` |
| 6 | "Download AUN Care Free" band | the button `<a>` | `[aun_app_get context="cta"]` |
| 7 | FAQ | the whole FAQ text block (its `<style>`, the H2, the blue rule and the `<div class="aun-faq">` list) | `[aun_app_faq]` |

Cards 2 and 3 of "How to Get Started", "Why We Built It" and the ecosystem links stay as they
are, with their existing Bangla translations.

### 3. Homepage
The "Most brands sell you a box. We stayed." block: replace the sentence
"**AUN Care** keeps everything that happens after you buy in one place — warranty, spare parts,
repairs and support." (inside its `<p style=…>`) with `[aun_app_text key="home_teaser"]`.
The "Get the AUN Care App" button stays (it goes to `/aun-care-app/`, which is right for SEO).

### 4. Footer
Appearance → Widgets → LET'S CONNECT block: replace everything from
`<!-- ===… AUN CARE — footer app block` to `/AUN CARE footer app block ============ -->`
with `[aun_app_footer]` (same block, under `[follow …]`).

### 5. Rank Math, on `/aun-care-app/`
- **Title:** `AUN Care App — Warranty, Repairs & Phone Remote | AUN Projector BD`
- **Description:** `Free Android app for AUN projector owners in Bangladesh: check your warranty, use your phone as the projector remote, order genuine spare parts, and track repairs. Bangla & English.`
- **Focus keywords:** add `projector remote app`, `phone remote for projector`.
- **Social image:** upload `animation\playstore\play-feature-graphic-1024x500.png` (already says "and your phone as the remote") and set it as the Facebook/Twitter image.
- In TranslatePress, translate the new title/description for `/bn/`:
  - `AUN Care অ্যাপ — ওয়ারেন্টি, রিপেয়ার ও ফোন রিমোট | AUN Projector BD`
  - `AUN প্রজেক্টরের ফ্রি অ্যান্ড্রয়েড অ্যাপ: ওয়ারেন্টি চেক করুন, ফোনকেই প্রজেক্টরের রিমোট বানান, অরিজিনাল স্পেয়ার পার্টস অর্ডার করুন আর রিপেয়ার ট্র্যাক করুন। বাংলা ও ইংরেজি।`

### 6. Checks after deploying
- `https://aun-projector.com.bd/llms.txt` → plain text starting `# AUN Projector Bangladesh`.
- `/aun-care-app/` and `/bn/aun-care-app/`: remote section, new FAQ, screenshots; view source →
  `"@type":"MobileApplication"` with "phone as the projector remote" in `featureList`, and a
  `"@type":"FAQPage"` block.
- Google Rich Results Test on `/aun-care-app/` → no errors.
- A005 product page (`/bn/` too) → the remote sentence under "Every AUN projector is backed by…".
- Search Console → URL Inspection → `/aun-care-app/` → Request indexing.

---

## Part 2 — launch day (after Google publishes the listing)

Follow `aun-app-reinstall-announcement.md`. The website part is one tick:
**Settings → AUN Care App → "The app is live on Google Play" → Save → WP Rocket: Clear cache.**

That one switch:
- redirects `/get-aun-care-app/` (+ `/bn/`) to Google Play (302) — the footer QR code, every old
  link and old app versions' Update button all land on Play. There is no way round it: the
  website never serves the APK again (owner decision 2026-12-08 — everyone moves to Play);
- turns the hero and bottom buttons into a "Get it on Google Play" badge, with a note for
  website-install users that jumps to the new FAQ "I installed the app from your website before…";
- changes step 1 to "Install From Google Play" and the FAQ ("Is the app on Google Play?" → yes,
  "unknown source" answer removed, reinstall answer added);
- points the install bar's "Get" and the footer badge at Google Play;
- sets the structured data's download URL to Google Play and adds it as `sameAs`;
- every Play link carries a tag (`app_page_hero`, `footer`, `install_bar`…) so Play Console →
  Acquisition shows which part of the site brought each install.

After the switch: Search Console → request indexing of `/aun-care-app/` again.

**A day after launch, once Play installs work — remove the APK from the server** (File Manager):
- delete the APK file(s) in `wp-content/uploads/app/` (`*.apk` / `*.pkg`);
- delete the downloader mu-plugin `wp-content/mu-plugins/aun-app-apk-download.php`;
- WP Rocket → Clear cache.
The 1.7.1 redirect already hides both; deleting them makes sure no old direct link still works.
