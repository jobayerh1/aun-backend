# Kohthai Bag Bangladesh — social media plan

Owner brief (2026-10-15): Claude runs the Kohthai FB page + Instagram — sets the plan, makes the content, schedules it,
cross-checks the schedule so nothing overlaps, follows women's / Bangladeshi cultural occasions and trends.
Graphics come from kohthaibd.com product photos; out-of-stock items are never featured. Model photos can be made by the
owner in ChatGPT / Gemini from prompts I write.

## Accounts
- Facebook: **Kohthai Bag Bangladesh** — facebook.com/KohthaiBD — page/asset id `396178826921272`, ~2.8K followers
- Instagram: **kohthaibd** (posts go out together with FB from the same composer)
- Business Suite (business id `1336683634275746`):
  - Scheduled: `business.facebook.com/latest/posts/scheduled_posts?asset_id=396178826921272&business_id=1336683634275746`
  - Published: same URL with `published_posts`
  - Composer: `business.facebook.com/latest/composer/?asset_id=396178826921272&business_id=1336683634275746`
- Ad account: "Payment required — ads paused" (as of 2026-10-15). Organic posts are unaffected.

## What the page did before I took over (published list, last 90 days)
Product-photo posts with an English caption + link + hashtags at 9–10 PM, about **1 per week**:
Sep 21 Rodeo crossbody · Sep 29 Versatile shoulder · Oct 5 Monogram tote Reel (377K reach — the only big one, a Reel) ·
Oct 12 Pillow handbag. Earlier: Retro embroidered crossbody, Luxurious commuter tote, Round pleated clutch.
Organic photo posts reach only 5–140 people → **Reels are where the reach is.**

## Cadence — 4 posts a week, at most 1 a day
| Slot | Format | What |
|---|---|---|
| 1 | **Reel (motion graphic, 9:16, 10–15 s, with music)** | One in-stock bag: hero photo → colours → inside/size → price/CTA |
| 2 | **Carousel or still (4:5)** | Occasion edit (Puja, wedding season, Eid…) or "what fits inside" / size guide |
| 3 | **Model / lifestyle photo** | Supplier on-model photos first; AI model photos (owner makes them in ChatGPT/Gemini from my prompt) when a bag has none |
| 4 | **Engagement** | This-or-that, "which colour?", occasion greeting |
Times: **9:00 PM** BD (the page's habit), FB + IG together. Greetings go out in the morning (~10–11 AM).
Language: Bangla hook + short English line; link to the product page; 4–6 hashtags.

## Rules
1. **Stock check before every booking** — Store API `kohthaibd.com/wp-json/wc/store/v1/products?per_page=100`, then each
   variation `…/products/<variation_id>`. Feature only colours that are in stock. ⚠️ `is_in_stock: true` with
   `low_stock_remaining: 0` = backorder → treat as OUT (2026-10-15: Elegant Flap Crossbody all colours, Magnetic Flap
   Shoulder Bag). Don't feature a colour with 1 left as the hero.
2. **Cross-check the Scheduled list before AND after every booking**; max one post per platform per day. Owner may edit
   the schedule himself.
3. **Always schedule, never instant-publish.** The button must say "Schedule".
4. **Copy rules:** no warranty claims ever (bags); never "free / easy / hassle-free / no-questions returns" — the policy
   is a 7-day conditional return (damaged / wrong / not as described), customer pays return shipping.
5. Don't feature the same bag twice within ~3 weeks; rotate categories (shoulder / crossbody / tote / clutch / handbag).
6. ⭐ **OWNER RULE (2026-10-15): the owners are Muslim — NO Hindu / other-religion festival content at all** (Durga Puja,
   Bijoya, Kali Puja, Diwali, Christmas…): no greeting, no "Puja look", no festive-red tie-in, no hashtag, and no copy like
   "holiday" that only means those holidays. Islamic occasions (Ramadan, Eid) and national days are fine.
7. AI model photos: the bag must match the real product (shape, hardware, colour); never pass an AI photo off as a
   customer photo.

## Occasion calendar (verified dates) — only occasions allowed by rule 6
- Wedding / dawat / gaye-holud season: Nov–Feb (clutches, party bags) ← main hook for Nov–Jan
- Winter: from mid-Nov (darker tones, totes for layered outfits)
- 11.11 online-sale day (Wed 11 Nov), Black Friday 27 Nov (only if there is an actual offer)
- Begum Rokeya Day 9 Dec (women's education pioneer) · Victory Day 16 Dec · New Year
- 21 Feb (Shaheed Dibosh — respectful, no selling) · International Women's Day 8 Mar · Independence Day 26 Mar
- Ramadan ~Feb 2027 → Eid-ul-Fitr ~Mar 2027 (biggest bag-buying season — plan from early Feb)
- International (fits a women's bag brand): Mother's Day **Sun 9 May 2027** (gift-for-ammu angle) · Women's Day 8 Mar ·
  International Day of the Girl 11 Oct · World Kindness Day 13 Nov (light, no selling). Not relevant: Men's Day, Children's Day.
- ❓ Ask the owner before using: Pohela Boishakh, Nobanno, Pohela Falgun, Valentine's Day
- ⛔ Never: Durga Puja / Bijoya (Oct 17–21 2026), Kali Puja / Diwali (Nov 8 2026), Christmas, other religious festivals

## ⭐ Format rotation rule (owner, 2026-10-21)
"Photo post, then motion animation, then video — shuffle them, never the same content back to back."
→ cycle **VIDEO (real footage edit) → PHOTO (still/carousel) → MOTION (animated Reel)** and repeat; every post a
different bag or topic; each review photo / video clip used once. A YouTube clip is only ever used inside a NEW edit
(own text, own music, square clip framed in 9:16) — never re-uploaded as-is.

## Calendar log
**Batch 3 — 1–14 Nov (theme: wedding/dawat season opens · early winter · 11.11 shopping day). Rotation V P M V P M V:**
| Date (2026) | Time | Format | Content | Files | Status |
|---|---|---|---|---|---|
| Sun Nov 1 | 9:00 PM | **VIDEO** edit (YT Bogu4XOCM18) | "বিয়ের মৌসুম শুরু" — Round Pleated Dinner Clutch: 4 colours → opens (phone+lipstick) → on model · ৳2,290 | `2026-11a/out/n1-*.mp4` | ✅ SCHEDULED FB+IG 2026-10-21, image verified |
| Tue Nov 3 | 9:00 PM | **PHOTO** (customer photo, new layout) | Chic Metal Lock Pillow Handbag, Red — Mousumi's photo + review "looks exactly like the picture" | `2026-11a/out/n2.jpg` | ✅ SCHEDULED FB+IG 2026-10-21, image verified |
| Thu Nov 5 | 9:00 PM | **MOTION** Reel | "কোন অনুষ্ঠানে কোন ব্যাগ?" — dawat→clutch · office→handbag · campus→crossbody · daily→tote (from the site's How-to-choose guide) | `2026-11a/out/n3-*.mp4` | ✅ SCHEDULED FB+IG 2026-10-21, image verified |
| Sat Nov 7 | 9:00 PM | **VIDEO** edit (YT GEMa5eC4ayc) | Fashionable High-End Chain Small Square — quilt + chain close-ups, what fits, on model · ৳4,250 · "স্টক সীমিত" | `2026-11a/out/n4-*.mp4` | ✅ SCHEDULED FB+IG 2026-10-21, image verified |
| Tue Nov 10 | 9:00 PM | **PHOTO** (offer teaser + engagement) | "কাল থেকে 11.11 অফার" — সব ব্যাগে ১০% ছাড়, coupon KOHTHAI1111, 11–13 Nov + 4-bag wishlist "comment your number" (replaced the no-offer n5 after the owner OK'd the offer; old n5 rows moved to Drafts) | `2026-11a/out/n5b.jpg` | ✅ RE-SCHEDULED FB+IG 2026-10-22, image verified |
| **Wed Nov 11** | **10:00 AM** | **VIDEO** offer Reel | "11.11 অফার শুরু!" — 10% off ALL bags, coupon KOHTHAI1111, 11–13 Nov; clips from the 4 YT sources + offer cards. Music: "Upbeat Forever" by Kevin MacLeod (incompetech.com), CC BY 3.0 — credit line is in the caption (licence file `2026-11a/music/LICENSE-CREDITS.md`) | `2026-11a/out/n8-reel-offer.mp4` | ✅ SCHEDULED FB+IG 2026-10-22, Meta copyright check passed, image verified |
| Thu Nov 12 | 9:00 PM | **MOTION** Reel | Trendy PU Leather Tote — winter/office tote, + Antara's real photo (review: packaging & service). Caption now opens with "🎉 11.11 অফার চলছে — কুপন KOHTHAI1111…১৩ নভেম্বর পর্যন্ত"; FB cover re-picked to the hero frame | `2026-11a/out/n6-*.mp4` | ✅ SCHEDULED FB+IG 2026-10-21; caption edited 2026-10-22 (both) |
| **Fri Nov 13** | **12:05 AM** | **STORY** (FB+IG, 24 h) | "আজই শেষ দিন" — last day of the offer, coupon, "আজ রাত ১২টা পর্যন্ত"; FB swipe-up link → /shop/. 12:05 AM so the 24-h story expires right as the coupon ends | `2026-11a/out/n9-story.jpg` | ✅ SCHEDULED FB+IG 2026-10-22 (Stories → Scheduled tab), image verified |
| Sat Nov 14 | 9:00 PM | **VIDEO** edit (YT DXUO3IJEojo) | Velvet Rhinestone Clutch — "শাড়ির সাথে ঝলমল" wedding weekend, Black · Red | `2026-11a/out/n7-*.mp4` | ✅ SCHEDULED FB+IG 2026-10-21, image verified |
**11.11 offer (owner OK 2026-10-21):** 10% off ALL bags, coupon **KOHTHAI1111**, valid 11–13 Nov. Owner creates the
coupon in WooCommerce (Percentage 10, no product limits, expiry date 14 Nov = expires 00:00 on the 14th; publish it on
11 Nov morning or schedule its publish). Feed: Nov 10 teaser → Nov 11 offer Reel → Nov 12 caption reminder; Nov 13 is a
Story (not a feed post) so the feed doesn't get two offer posts in a row.
Skipped on purpose: Sun 8 Nov (no post that day). **Next batch needed from Sun 15 Nov** (FB's composer only allows ~4 weeks
ahead — on 2026-10-21 dates after 19 Nov were greyed out). Ideas queued: Pillow video SMj4Ds3AW8U (VIDEO), Nobanno 16 Nov
(ASK owner first), winter colours, Black Friday 27 Nov only with a real offer, Woven video GDLyo37Umg0.
⚠️ The upload tool caps one file at 10 MB → re-encode reels with crf 22 before uploading (keep the -hq master). Pillow video (SMj4Ds3AW8U) held for later — Pillow gets the Nov 3 photo.

Drafts tab holds 6 stale Puja/Bijoya-image drafts (moved there 2026-10-15) — owner may delete them; never re-schedule.

| Date (2026) | Time | Format | Content | Files | Status |
|---|---|---|---|---|---|
| Fri Oct 16 | 9:00 PM | Carousel (4) | Wedding & dawat clutch edit — Velvet Rhinestone + Elegant Evening clutch | `2026-10/out/p1-*` | ✅ SCHEDULED FB+IG, images verified in Post details 2026-10-15 |
| Sun Oct 18 | 9:00 PM | Reel | Soft PU Leather Shoulder Bag — "আপনার রঙ কোনটা?", 3 colours, inside, size | `2026-10/out/p2-reel.mp4` | ✅ SCHEDULED FB+IG, images verified in Post details 2026-10-15 |
| Wed Oct 21 | 9:00 PM | Still | Woven Pattern Shoulder Bag (replaced the cancelled Bijoya greeting) | `2026-10/out/p3.jpg` | ✅ SCHEDULED FB+IG, images verified in Post details 2026-10-15 |
| Fri Oct 23 | 9:00 PM | Still (engagement) | Weekend this-or-that: Trendy Tote vs Stylish Crossbody (on-model photos) | `2026-10/out/p4.jpg` | ✅ SCHEDULED FB+IG, images verified in Post details 2026-10-15 |
| Sun Oct 25 | 9:00 PM | **Reel** (motion graphic + 1 real customer photo) | Vintage Tassel Messenger — Green & Pink (Black sold out), tassel, strap, inside, 27×19×7 cm, ৳1,950 | `2026-10b/out/q1-reel-tassel.mp4` | ✅ SCHEDULED FB+IG 2026-10-18, image verified in Post details |
| Tue Oct 27 | 9:00 PM | **Customer-photo still** (social proof) | Elegant PU Leather Handbag, Black — Safia's real photo + her 5★ review; Black · Flower Style Beige, 30×21×13 cm, fits a tablet | `2026-10b/out/q2-review.jpg` | ✅ SCHEDULED FB+IG 2026-10-18, image verified in Post details |
| Thu Oct 29 | 9:00 PM | **Educational carousel** (5) | "PU লেদার ব্যাগ যত্নের ৪ টিপস" — from the site's Bag Care guide; no product hero, links the guide | `2026-10b/out/q3-*.jpg` | ✅ SCHEDULED FB+IG 2026-10-18, image verified in Post details |
| Sat Oct 31 | 9:00 PM | **Styling carousel** (on-model, 3) | Fashionable PU Leather Shoulder Bag, Black / White — "এক ব্যাগ, তিন লুক" (office / dawat / casual), 27×20×6 cm | `2026-10b/out/q4-*.jpg` | ✅ SCHEDULED FB+IG 2026-10-18, image verified in Post details |

Batch-2 mix = Reel · customer photo · education · styling — none repeats a week-1 format+bag (week 1 = clutch carousel,
Soft PU Reel, Woven still, this-or-that).

## Video library — youtube.com/@kohthaibd (checked 2026-10-18)
19 videos = 17 Shorts + 2 long (Trendy Tote 0:25, Stylish Crossbody 0:19). ⚠️ **All of them are ALREADY posted as Reels on
BOTH the FB page (~16 reels, incl. a GIVEAWAY reel at 13K views — the page's best) and IG kohthaibd (17 reels).**
→ Re-uploading a video as-is = a repeat. Use the footage only as RAW CLIPS inside NEW edits (new hook/text/music,
compilations, cut-downs). Files: owner downloads originals from YouTube Studio, or ask before installing a downloader.
| Video id | Bag | Stock 2026-10-18 | Re-use idea |
|---|---|---|---|
| Bogu4XOCM18 | Round Pleated Dinner Clutch | all 4 colours, 2 each | ⭐ wedding-season clutch Reel (Nov) |
| DXUO3IJEojo | Velvet Rhinestone Clutch ("sparkle to your saree") | Black 2, Red 1 | wedding compilation, not before ~Nov 8 (carousel Oct 16) |
| GEMa5eC4ayc | Luxury Black Chain Shoulder (≈ Fashionable High-End Chain Small Square, 2107) | 2 | party/dawat clip |
| tUnExtJfYdQ | Retro Embroidered Crossbody | Sea Blue 1, Khaki 1 (Tea Green out) | only if the clip doesn't show Tea Green; last pieces |
| bUSme6zuVwQ | Versatile Soft PU Shoulder | 1 each | everyday compilation |
| SMj4Ds3AW8U | Chic Metal Lock Pillow | 2 each | "what fits inside" compilation |
| raP_1SAtY2Y | Luxurious Large Commuter Tote | 1 left | skip (last piece) |
| UIrNTsicbgI | Monogram Tote | 2 | skip (was the Oct 5 Reel) |
| GDLyo37Umg0 · v6hNGg9Ibks · fVDA3jtCCSE/GXbUPPvcdto · LzHZwWzDOgA · SUYsyo_qkRs · (Stylish Crossbody long video) | Woven · Soft PU · Elegant Handbag · Fashionable Shoulder · Trendy Tote · Stylish Crossbody | in stock | featured in Oct → from late Nov |
| DmT5xSgRfPs · _UuyJBikUu8 · sgTYs7HUUKY · 5MJG5GhL5yg | Elegant Flap Crossbody · Magnetic Flap · Wave Square · ("everyday style" — bag unidentified) | OUT / not in catalogue / ? | ⛔ / check first |
**Downloaded 2026-10-21 via YouTube Studio (owner's Chrome, Kohthai channel) → `social/kohthai/video-src/`.** ⚠️ Studio's
Download gives **720p only** (not the 4K original); 3 of 4 are SQUARE 720×720 → frame them inside a 9:16 layout, never
stretch. Every clip ends with a ~3–4 s Kohthai logo outro → trim it. Contact sheets in `video-src/_frames/`.
| File | Len | Usable shots (approx. s) |
|---|---|---|
| yt-Bogu4XOCM18-round-pleated-clutch.mp4 | 43 s, 720² | 0–8 all 4 colours lined up · 8–20 opens, phone + lipstick inside · 20–30 pleat/clasp close-ups · 30–38 held by model (black dress) · 38+ outro |
| yt-DXUO3IJEojo-velvet-clutch.mp4 | 27 s, 720×1280 | 0–4 black in hands (grey gown) · 4–22 red + black on table, lipstick goes in, ring clasp · 22+ outro |
| yt-GEMa5eC4ayc-black-chain-square.mp4 | 32 s, 720² | 0–6 3 angles · 6–12 quilt + chain close-ups · 12–26 opens, phone/AirPods/wallet go in · 26–28 on model · 28+ outro (shows BLACK only) |
| yt-SMj4Ds3AW8U-pillow-handbag.mp4 | 23 s, 720² | 0–14 brown on turntable + T-clasp/stitch close-ups · 14–20 what-fits demo · 20+ outro (BROWN only) |
Next to download when needed (same Studio route): Versatile bUSme6zuVwQ, Woven GDLyo37Umg0, Elegant Handbag GXbUPPvcdto.
Also seen: IG bio says "1–2 Day Delivery" but the Shipping Policy says 1–3 business days — flag to owner.

## Photo use log (product photos are reusable, but don't repeat the same shot within a month)
| Photo | Used |
|---|---|
| velvet-01 (red+black), velvet-04 (ring detail), velvet-05 (inside) | Oct 16 carousel |
| var-evening-6 (pink), evening-06 (inside, green) | Oct 16 carousel |
| softpu-03/04/02/01/13/05/00 | Oct 18 Reel |
| woven-06 (brown/beige in hand) | Oct 21 still |
| tassel-00 (pink), tassel-02 (green), tassel-12c (inside, supplier text cropped off) + review r09 | Oct 25 Reel |
| review r00 (Safia, black handbag) | Oct 27 still |
| handbag-05, tassel-08, handbag-11, handbag-07 (detail shots) | Oct 29 care carousel |
| fashion-09, fashion-04, fashion-00, fashion-08 | Oct 31 styling carousel |
| YT clip Bogu4XOCM18 (Round Pleated) | Nov 1 video edit |
| review r06 (Mousumi, red Pillow) | Nov 3 polaroid still |
| var-evening-6, handbag-00, crossbody-00, woven-00 (as examples) | Nov 5 occasion Reel |
| YT clip GEMa5eC4ayc (Black Chain square) | Nov 7 video edit |
| rodeo-00, versatile-00, retro-00, softpu-02 | Nov 10 wishlist/teaser (rodeo, versatile, retro + pillow-00 again on the Nov 13 story) |
| YT clips Bogu4XOCM18 · DXUO3IJEojo · GEMa5eC4ayc · SMj4Ds3AW8U (short cuts) | Nov 11 offer Reel |
| tote-00/01/02/09 + review r14 (Antara) | Nov 12 tote Reel |
| YT clip DXUO3IJEojo (Velvet) | Nov 14 video edit |
| tote-03 (brown on model), crossbody-08 (khaki on model) | Oct 23 this-or-that |

## Customer review photo registry — SCARCE, one per post, never reuse
Found 2026-10-18 on product pages (CusRev). Files in `social/kohthai/assets-reviews/`.
⚠️ Filenames `e7b6676b-…-1_all_NN.jpg` look like 1688 supplier "buyer show" images, NOT our customers → never label them
"customer photo". Phone-camera names (1000020xxx, IMG_xxxx, WhatsApp-Image-…) are treated as genuine.
⚠️ Some review TEXT is templated (identical "Simply amazing bag! Absolutely loved the build quality." under two names) →
don't quote that text.
| File | Bag | Reviewer (photo's own review) | Usable? | Used |
|---|---|---|---|---|
| r00-1175 | Elegant PU Handbag, Black | Safia alam ★5 "It's really good product" | ✅ | **Oct 27 still** |
| r01/r02-1175 | Elegant PU Handbag, Flower Coffee | Safia alam | ⛔ colour sold out | — |
| r03-1569 | Soft PU Shoulder (dark) | Mukti ★5 "সুন্দর" | ✅ (hands only) | — |
| r04-1625 | Woven, Black | Shanta Islam ★5 "arrived quickly" | ✅ | — (Woven used Oct 21) |
| r05-1625 | Woven, Brown/Beige on person | Shanta Islam | ✅ face cropped | — |
| r06-1679 | Pillow handbag, Red | Mousumi mou ★5 "looks exactly like the picture" | ✅ | **Nov 3 still** |
| r07-1722 | Vintage Tassel, Pink | Juthi (templated text) | ⚠️ supplier-style filename | — |
| r08/r09-1722 | Vintage Tassel, Green (inside / with strap) | Juthi (templated text) | ✅ photo only, no quote | **r09 → Oct 25 Reel** |
| r10-2171 | Retro Embroidered, Sea Blue | Papia akter ★5 "Mashallah 😊" | ✅ (only 1 left in stock) | — |
| r11-2171 | Retro Embroidered, Tea Green | Papia akter | ⛔ sold out + supplier-style name | — |
| r12-454 | Stylish Crossbody (mint) on person | Muna begum ★5 "cute party bag" | ✅ face not shown | — |
| r13/r14/r15-476 | Trendy Tote on person | Antara R. ★5 "packaging and service was top notch" | ✅ | **r14 → Nov 12 Reel** (r13, r15 unused) |

## Business Suite gotchas (Kohthai)
- ⛔ **NEVER swap images by editing a scheduled post.** Edit composer shows the new image in its preview and saves the
  CAPTION, but the MEDIA silently stays the old one (2026-10-15: all 6 edited entries kept the Puja/Bijoya images; owner
  caught it from screenshots). To change media: row "…" → Manage post (click twice) → **Move to Drafts** → confirm, then
  create a fresh post in the composer. FB and IG copies are separate rows.
- ⭐ **VERIFY BY IMAGE, not caption:** after scheduling, open each row's Post details panel and look at the picture.
  The caption-text check alone passed while the images were wrong.
- Caption typing: click box, type in 2–3 chunks, hashtags last + Escape (one long type with hashtags garbled once).
- Edit-composer Schedule pops "Leave page?" → Continue editing (only relevant for caption-only edits).
- Reel composer: Create → Edit → Share; on Share pick "Schedule" (never "Share now"), set FB + IG date/time, footer Schedule.
  It shares to FB story by default.
- ⚠️ Gallery photo #1 of the Elegant Evening Clutch is CHAMPAGNE — not a colour on sale; use the variation photos.
- Editing a scheduled REEL caption: row "…" → Manage post → Edit reel → ctrl+a, Delete, retype in chunks (inserting at the
  start garbles Bangla). FB edit also has a cover picker (auto covers can be a blank dark frame → pick the hero frame);
  the IG edit dialog has caption only. ⚠️ In the IG dialog **Escape pops "Exit without saving"** → click Cancel, not Exit.
- **Stories CAN be scheduled:** Create post ▾ → Create story → one composer for FB+IG, upload trick works, "Add link"
  = swipe-up (FB only), Schedule → separate FB / IG date+time rows. Listed under Content → Stories → Scheduled (the
  Planner calendar does not show them). Moved-to-Drafts posts leave "Failed to publish" placeholder rows — ignore.
- Music: own numpy scores, or CC BY tracks with the credit line in the caption (Kevin MacLeod / incompetech, licence
  verified on Wikimedia Commons). Never trending commercial songs.
