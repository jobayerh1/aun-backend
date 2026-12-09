# AUN Care: security and product-data audit (2026-12-08)

Scope:
- the Flutter app `C:\dev\aun-app` (2.8.0+148, 73 Dart files, about 52k lines);
- its server plugin `aun-app-api` (1.119.0, 34 PHP files, about 30k lines, 60 API routes).

Method: I read the code. Nothing was attacked live. Each finding below names the file and line.

---

## Part 1: security

### What is already done well

- **No secrets inside the app.** It holds only the public API address, the privacy and deletion
  URLs, and Firebase's `google-services.json`, which is public by design. No passwords, API keys
  or shared secrets. That is the right design, because anything inside an app can be extracted.
- **Login tokens:** 32 random bytes, stored only as a keyed hash on the server, expire after
  180 days, and are deleted on logout and on account deletion.
- **OTP:** 6 digits from a cryptographic random source, stored hashed, compared in constant
  time, valid 3 minutes, 5 wrong tries kill the code, daily caps per phone and per IP. The IP is
  taken from Cloudflare's header only when the request really comes from Cloudflare.
- **Per-customer checks:** every endpoint that takes a serial, job sheet, ticket, attachment,
  parts reference or repair reference checks that it belongs to the caller.
- **Another owner's serial:** looking one up shows only a masked phone number.
- **SQL:** all database queries are prepared. The few that are not contain only table names.
- **Uploads:** checked as real images (`getimagesizefromstring`), forced to an image extension,
  size-capped and rate-limited.
- **Android manifest:**
  - backups off, cleartext HTTP off;
  - only the main activity is exported, and the FileProvider is private;
  - the microphone and media permissions that plugins add are stripped.
- **WebViews:**
  - the video and payment WebViews may only load their own page;
  - `intent:` links are blocked;
  - payment success is confirmed by the server, never by what the WebView shows.
- **Server-supplied links:** only `https`, `tel`, `mailto`, `sms` and `whatsapp` can be opened.

### Findings, most serious first

| # | Severity | Finding | Where |
|---|---|---|---|
| S1 | 🔴 High | **Free parts for any projector.** A spare-parts request checks that the serial is yours, then takes the **purchase date and model from the phone**. "In warranty" (free parts) is worked out from that date. Anyone can call the API with their own login, give an out-of-warranty serial and today's date, and the request is filed as *in warranty*. A modified or old app copy can do the same by accident. | `class-aun-app-rest.php` ~1030 (`'purchase_date' => $request->get_param(...)`); `class-aun-app-services.php` ~417–423 (`warranty_in` from that date) |
| S2 | 🟠 Medium | **App login can land in someone else's website account.** The app signs a number in to *any* website account whose `billing_phone` equals it. A customer can type any number as their billing phone in My Account. So someone can put a victim's number on their own website account; when the victim later logs into the app, the victim's projectors, parts orders and reward coupons are filed under an account the other person has the website password for. When several accounts share a number, which one is used is arbitrary. | `class-aun-app-phone.php` `find_users()`; `class-aun-app-rest.php` `auth_verify_otp()` |
| S3 | 🟡 Low–Med | **OTP guess limit can be raced.** The wrong-try counter is read, increased and written back as separate steps. Hundreds of simultaneous guesses all see "0 tries so far", so the 5-try limit does not hold for parallel requests. There is also no per-IP limit on *checking* codes (only on sending them). The odds are still small (6 digits, codes live 3 minutes), but the limit should be real. | `class-aun-app-otp.php` `verify()` (~319–337) |
| S4 | 🟡 Low | **Bug-report screenshots are public files.** They are saved in the normal media library at `/wp-content/uploads/…/aun-bug-<time>-<6 random>.jpg`. A screenshot can show a customer's phone number, address or serial. The name is hard to guess, but they belong in a private folder. | `class-aun-app-content.php` `store_feedback_image()` |
| S5 | 🟡 Low | **Firebase key not confirmed restricted.** The key in `google-services.json` is public by design, so it should be locked to our package name plus **both** signing certificates (upload key + Play app-signing key) in Google Cloud Console. I can't see that console, so this needs checking. | Google Cloud Console → Credentials |

### Can someone reverse-engineer the app?

**Yes. Anyone can, for any Android app, and ours is easier than it needs to be.**
- Release builds use **no `--obfuscate`**, and **R8 shrinking is off** (`gradle.properties`
  `shrink=false`, kept because R8 broke the barcode scanner).
- With free tools (jadx for the Android layer, and blutter for Flutter's compiled `libapp.so`),
  a skilled person can recover class and function names, every string and every API path.
- **What they would get:** the list of our API endpoints and how the app calls them. **No
  passwords or keys**, because none are in the app.
- So reverse-engineering does not open the door by itself. The real protection is the server
  refusing anything the caller isn't allowed to do. That is why S1 matters: it is exactly the
  kind of thing a person reading the code would find.

Worth doing (cheap):
1. Build with `--obfuscate --split-debug-info=<folder>` in both `build-aun-app*.cmd`, and keep
   that folder per version so crash reports can still be decoded. This removes the readable
   names, which makes the code much slower to study. It does not make it impossible.
2. Optional, later: **Play Integrity API** on login and OTP requests, so the server can refuse
   modified apps and scripts. Only worth it if abuse is actually seen.

---

## Part 2: where the app gets the product name and SKU

### The sources of "which projector is this?" (there are six)

| # | Source | Holds | Written by |
|---|---|---|---|
| A | **ERP (UltimatePOS) product** | product id + **SKU** (e.g. `APB-A005-GRY`) | staff, at sale |
| B | **Warranty plugin `slb_products` / `slb_serials`** | its own product id, name, `erp_product_id`; serial → product id + SKU | hourly sync from the ERP |
| C | **WooCommerce products** | product id, **title**, SKUs on variations, `_aun_erp_product_id` | website editors |
| D | **Help-centre plugin `aun_hc_models()`** | a model **label text** ("A005 Pro") + "certified Google TV" flag | hand-written in the plugin |
| E | **The app's device rows** `aun_app_devices` / `slb_registrations` | model **name text**, slb id, ERP id, SKU | registration |
| F | **What the phone sends** | model name + purchase date on parts and repair requests | the app (or anyone calling the API) |

A is the only real source. B and C are copies of it, joined by ERP id and SKU. D, E-text and F
are **names**. Names are where it breaks: "A005" vs "A005 Pro", or a website title rewritten for
SEO.

### What each service uses

| Service in the app | How it finds the product | Risk |
|---|---|---|
| My Devices, warranty days | ERP sale → ERP product id → slb id. Falls back to an **exact name** match | ✅ mostly ID; name fallback still there |
| Firmware, manuals, videos; "new firmware" push | slb product id (B) | 🟡 B is a second catalogue to keep in step |
| **Help tab FAQs** (incl. hiding non-Google-TV answers) | slb **name** → help-centre **label text** | 🔴 **name-to-name.** Rename either side and the model silently gets generic FAQs, the wrong Google TV answers, or none |
| Phone remote | SKU → WooCommerce product → per-SKU / per-product setting; built-in defaults by name | ✅ ID first (fixed in 1.118.1 / 1.119.0) |
| **Dust-filter reminders** | SKU → WooCommerce product ✅, **but the setting is saved under the product's TITLE** | 🔴 **editing a product title for SEO silently loses that model's dust-filter setting**: wrong reminders or none |
| Spare parts request | model + purchase date **as sent by the phone** | 🔴 S1: wrong model on the order, and a fake date gives free parts |
| Repair request | model **as sent by the phone** | 🟠 job sheet can carry a wrong or stale model name |
| Spare-parts warranty rule | its own "12 months + 4 days" setting | 🟠 **a second warranty rule.** The device's real warranty comes from the ERP (`warranty_duration`), so the app can show "in warranty" while parts says "out", or the reverse |
| Owner Rewards (showroom + web) | ERP sale → WooCommerce product by SKU / ERP id | ✅ |
| Planner / Help me choose | WooCommerce catalogue | ✅ |
| Website "phone remote" lists (aun-care-promo) | `AUN_App_Remote::for_product()` with a hard-coded fallback list of WooCommerce IDs | 🟡 fallback list must be kept in step by hand |
| Ownership transfers | copies the model **name** | 🟡 display only |

### The fix: one key everywhere

**The ERP product id, with its SKU, is the one identity.** Every other list carries it, and
nothing decides by name.

| Step | Change | Fixes |
|---|---|---|
| 1 | Parts + repair requests: the server takes model, purchase date and **warranty** from the device record it just checked ownership of, and ignores what the phone sends. | S1, wrong models on orders, the second warranty rule |
| 2 | Dust-filter settings keyed by product **id**, like the remote. Old title-keyed settings migrate automatically. | settings lost on a title change |
| 3 | Help-centre models carry the ERP product id (or SKU). The app matches on that and keeps the label for display only. | Help tab by name |
| 4 | Drop the last-resort name matches. Add an admin **"Product mapping health"** page that lists every ERP product and whether the warranty table and WooCommerce both carry its id/SKU, so a gap shows up before a customer sees it. | silent mismatches on new models |
| 5 | Security fixes S2–S4 (verified phone binding, atomic OTP counter + per-IP check limit, private screenshot folder), plus obfuscated builds. | S2–S4, reverse-engineering |

Steps 1 and 5 are server-only (app-api) and protect every installed app at once. Steps 2–4
touch app-api, the help-centre plugin and possibly the warranty plugin. No app rebuild is needed
for any of it.

---

## Part 3: what was fixed (app-api 1.120.0, same day)

> **Ship 1.120.2.** A pre-release review of 1.120.0 made one more fix in 1.120.1: when two accounts have proved the same number, the app login and every "this number's account" lookup now pick the same account. 1.120.2 then gave login codes a separate, higher per-connection daily cap (default 50; the per-number cap stays 10), because Bangladeshi operators put many customers behind one IP. Details and test results are in `aun-app-HANDOFF.md` (2026-12-08 late and night).

All server-side. **Every installed app is protected the moment 1.120.0 is live**, with no app update needed.
The only app-side change is to the build scripts (obfuscation), which takes effect from the next build.

| # | Fixed how | Where |
|---|---|---|
| S1 | Parts and repair requests now take the model, purchase date and **warranty** from the device record whose ownership the server just checked. The date the phone sends is ignored. The warranty is the device's own (ERP duration) plus the spare-parts grace days, so the app and the parts desk can no longer disagree. | `AUN_App_Warranty::owned_device()` / `parts_warranty_in()`; `rest.php` `parts_request` / `repairs_request` |
| **S0 (new, worse than S2)** | Found while fixing S2: **on every request** the app read "your number" from the website billing phone. A customer can edit that field in My Account, and checkout overwrites it, so typing someone else's number there showed **their projectors, repairs and parts orders** in your app. A gift order with the recipient's number did the same by accident. The app now uses the number the account **proved by OTP at login** (user meta `aun_app_phone`). Website-only accounts still use their billing phone. | `AUN_App_Phone::user_phone()` / `find_users()` |
| S2 | App login now goes, in order: (1) the account that already proved this number in the app; (2) a website account with this phone **only if** it has a delivered/completed order on this number, is not staff, and has not proved a different number; (3) otherwise a new account. | `AUN_App_Phone::login_user()`; `auth_verify_otp()` |
| — | **Upgrade safety:** on upgrade (DB v26), every account that already uses the app is stamped with the number the app uses for it **today**. Nobody's app changes on the day of the upgrade. | `aun_app_api_stamp_verified_phones()` |
| S3 | Each code check claims a numbered slot (1–5) in a new table **before** comparing, so parallel guesses cannot share a slot. There is a new per-IP limit of 30 wrong codes an hour (the showroom counter is exempt, same as the sending cap). Old rows are purged daily. If the table is ever missing, it falls back to the old counter, so logins never break. | `AUN_App_OTP::verify()` / `claim_attempt()`; table `aun_app_otp_tries` |
| S4 | New screenshots are saved in `uploads/aun-app-private/` (random 24-hex name, deny-all `.htaccess`, `index.php`). They are not added to the media library. Admins open them through an admin-only, nonce-checked viewer. Deleting an app account deletes its screenshots. Reports from before 1.120.0 keep their old links. | `AUN_App_Content::store_feedback_image()` / `serve_feedback_image()` |
| RE | Both build scripts now build with `--obfuscate --split-debug-info`. The decode key for crash reports is kept per version in `C:\dev\aun-app-symbols\<version>`. | `build-aun-app.cmd`, `build-aun-app-aab.cmd` |
| Step 2 | Dust-filter settings are now stored per product **id** (`p:<id>`). The old title-keyed settings are copied over automatically and kept. **Renaming a product no longer loses its setting.** | `AUN_App_Filters` |
| Step 3 | The Help tab finds the product by the warranty model's ERP id/SKU, not by name. This also gives discontinued models the right Google TV / Android answers. It falls back to the old name match only when no product is linked. | `AUN_App_Help::bundle()` |
| Step 4 | A new admin page, **AUN App → Product mapping** (read-only), lists every link that is missing: products without a SKU or ERP id, duplicate SKUs, warranty models no product answers to, devices that only resolve by name, and registrations whose serial is not in stock. The name fallbacks were **kept** as a last resort, so no customer loses a feature. This page shows each one so it can be fixed at the source. | `class-aun-app-mapping.php` |

**Still open (owner):**
- **S5:** in Google Cloud Console → Credentials, restrict the Android API key to package `bd.com.aunprojector.aun_app` plus both SHA-1s (upload key and Play app-signing key).
  Checked 2026-12-08: the "Android key (auto created by Firebase)" in project `aun-projector` had Application restrictions = None (API list already limited to 25). Play shows FOUR certificates, so add four rows (same package each):
  upload key `B1:EB:13:B2:E8:72:7C:81:57:74:EF:4C:A7:33:3A:D6:EC:10:2C:82` (also signs the website APK, verified with apksigner);
  Play app-signing classical `A6:12:5D:09:AC:A5:36:AB:3B:64:25:CB:96:C3:08:29:B4:31:EE:E0`;
  Play post-quantum `F2:6B:BC:E6:36:02:BE:3B:7E:07:82:7B:35:84:6F:C6:32:6C:28:54`;
  Play previous signing key (first used 6 Dec 2026) `DA:AB:23:E8:10:3E:81:35:02:5E:D4:BE:81:2C:85:4C:E0:C1:C1:87`.
  Leave the Browser key alone. After saving, test push on the website APK + an internal-testing install.
  ✅ **DONE 2026-12-08** by the owner: 4 rows saved (verified on the key page). Direct test against Firebase Installations: no app identity → 403, wrong certificate → 403, AUN Care with upload key → 200, with Play signing key → 200. Owner's WordPress test notification arrived on his phone.
- After deploying, open **AUN App → Product mapping** once and fix what it lists.
- A trade-off to know about: a customer with a **new SIM** who logs in on the new number gets a new app account. Their projectors follow the number in the ERP anyway. The same happens to a website customer who never had a delivered order on their number. This is deliberate: the old behaviour is what let accounts be taken over.
