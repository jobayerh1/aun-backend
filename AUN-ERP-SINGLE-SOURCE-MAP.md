# ERP as the single source: how the plugins connect today (2026-12-09)

**Goal (owner):** the ERP (portal.smartliving.com.bd) is the only source of sales, products, serials
and dealers. A plugin that needs ERP data asks the ERP directly. Nothing copies ERP data into
WordPress just to read it back later.

**Method:** I read the source of each plugin and of the ERP's API controllers:
- AUN Warranty & Registration 3.0.5;
- slb-repair-tracker 2.7.0;
- aun-spare-parts 0.52.0;
- slb-erp-sync 1.1.2;
- aun-app-api 1.120.3;
- in `aun-erp-repo`: `routes/api.php` and `routes/web.php`.

Live data was not queried. The counts to check are in §6.

---

## 1. The ERP's endpoints for the website (all server to server)

| ERP endpoint | Key (ERP `.env` → header) | Called by |
|---|---|---|
| `GET /api/warranty-serials` | `WARRANTY_API_SECRET` → `X-Warranty-Secret` | **slb-erp-sync** (hourly copy of dealer sales) |
| `GET /api/app-lookup/serial` | same `WARRANTY_API_SECRET` | **app-api** (`AUN_App_ERP`). The warranty plugin and spare parts reach it through app-api's class |
| `GET /api/app-lookup/phone` | same | **app-api** (a customer's own purchases) |
| `GET /api/sales-lookup` | `SALES_LOOKUP_API_SECRET` → `X-API-KEY` (WP: `AUN_SP_ERP_API_KEY` in wp-config) | **aun-spare-parts** only |
| `GET /api/repair-status` | `REPAIR_TRACK_API_KEY` → `X-API-KEY` | **slb-repair-tracker** and **app-api** |
| `POST /api/repair-quote` | same repair key | **slb-repair-tracker** (the app goes through the tracker's `app()` facade) |
| `POST /api/repair-payment` | same repair key | **slb-repair-tracker** |

That makes **three keys for one ERP**. Two endpoints, `sales-lookup` and `app-lookup`, answer the same
question ("which sale is this?") in different shapes.

## 2. What each WordPress plugin keeps, and whether it is a copy of the ERP

| Data in WordPress | Owner | What it is | Copy of ERP? |
|---|---|---|---|
| `slb_serials`, rows with `source = erp_sync` | sync writes it; warranty reads it | Dealer sales: serial, SKU, model, dealer, date | **Yes, the bridge.** Hourly. Never updated after insert except fill-ins (1.1.2 also refreshes the SKU) |
| `slb_serials`, rows added with "Paste serials" or CSV | warranty admin | Serials typed or imported by hand (probably dealer stock from **before the ERP**) | **No.** If they predate the ERP, the ERP does not have them |
| `slb_serials.registered` / `registration_id` | warranty | "This serial has a registration" | No (WordPress's own state) |
| `slb_products` (warranty models) | warranty admin, typed by hand + `erp_product_id` | Model names for the registration form. Firmware, manuals and Help are keyed on its id | **Hand-made duplicate** of ERP products |
| `slb_distributors` (shops) | warranty admin, typed by hand + `erp_customer_id` | Dealer name, address, code | **Hand-made duplicate** of ERP contacts (dealer group) |
| `slb_registrations` | warranty | A customer's claim on a dealer-sold unit, with approval and invoice photo | **No.** The ERP has no record of the end customer of a dealer sale. **Stays in WordPress** |
| `aun_app_devices` | app-api | Direct purchases the customer linked in the app: serial, model, date, ERP product id, SKU | **Partly.** The link (who proved ownership) is WordPress's own; model, date and SKU are copies. They are re-checked against the ERP daily |
| `aun_app_releases` / transfers | app-api | Ownership hand-overs | No. Stays |
| `aun_sp_legacy_sales` (spare parts) | spare parts | **inFlow archive:** about 5,400 orders over 6 years, **before the ERP** | **No. The ERP does not have these at all** |
| Spare-parts requests and quotes | spare parts | Parts requests, quotes, payments, tracking | No. Stays |
| Repair jobs, quotes, payments | **ERP** | Job sheets | Already **direct**. The tracker keeps only a resized image cache |
| WooCommerce products (SKU + `_aun_erp_product_id`) | website | What is for sale online | Needed by the shop. **The SKU must equal the ERP's** (see §4) |

## 3. Who calls whom inside WordPress (code, not data)

- **app-api is the hub:**
  - the ERP connection (`AUN_App_ERP`);
  - login codes (`AUN_App_OTP`);
  - phone numbers (`AUN_App_Phone`);
  - ownership (`AUN_App_Transfers`);
  - warranty length (`AUN_App_Warranty::erp_warranty_for_serial`).
- **The warranty plugin calls app-api** for ERP lookups (the serial-first form and filling a missing
  date or model), SMS codes (`regweb`), transfers and the warranty length. Every call is guarded with
  `class_exists`; without app-api it falls back to its own tables.
- **Spare parts calls:**
  - the warranty plugin, for the `slb_*` tables, `slb_phone_gate()` and `slb_warranty_end()`;
  - app-api, for `AUN_App_ERP::lookup_serial`, `register_device`, OTP and transfers;
  - its own ERP endpoint, `sales-lookup`.
- **The repair tracker calls the ERP directly.** From app-api it only borrows the repair key (when its
  own is empty), OTP and the client IP.
- **app-api calls:**
  - the warranty tables (models, serials, registrations, shops);
  - spare parts' classes (the app's parts screens);
  - the repair tracker's `app()` facade (quotations).
- ⚠️ **app-api reads the ERP address and key from the SYNC plugin's settings**
  (`get_option('slb_sync_settings')` in `AUN_App_ERP::settings()`). Removing slb-erp-sync today would
  cut the app off from the ERP: no direct-purchase lookup and no daily checks. **This must move first.**

## 4. Where the bridge copy still decides something

| Decision | Reads | Today's behaviour if the copy is stale |
|---|---|---|
| **Warranty registration auto-approval** (`slb_register`, `slb_reconcile_pending_registrations`) | `slb_serials` only | Serial not copied yet → `not_found`. Approved when the sync brings it (hook `slb_serial_synced`) or by the daily sweep. **The live ERP is used only to show model and shop on the form, never to approve** |
| Spare parts "is this a dealer's unit, which shop" | `slb_serials` + `slb_distributors`, then the ERP | Works; the ERP fills the gaps |
| App: which website product a registered unit is (remote, dust filter) | `slb_serials.product_sku` | The U002 Pro / U001 Pro case: an old SKU stays until refreshed (fixed in 1.120.3 + sync 1.1.2) |
| Warranty admin: serial list, search, counts | `slb_serials` | Shows only what was copied |

## 5. The plan: before launch, then after launch (agreed with owner 2026-12-09)

### 5.0 Before launch (owner does these; all tested, safe)

1. Upload **app-api 1.120.6** (`aun-app-api.zip`; 1.120.6 = 1.120.5 + case-specific advice): Plugins → Add New → Upload → *Replace current*.
   1.120.5 = 1.120.3 + the Product mapping page FIXES the link itself (editable ERP product ID column +
   one-click Link buttons) and never advises an ERP edit.
2. Upload **slb-erp-sync 1.1.2** (`slb-erp-sync.zip`) the same way (optional, harmless). Clear the WP Rocket cache.
3. **Do NOT touch the ERP SKUs** (owner, 2026-12-09: a product's main SKU and its variation SKU must
   never be the same; the earlier "copy the variation SKU into the top box" advice is withdrawn).
   *Why the two models don't match:* #64 (U002 Pro) and #62 (U001 Pro) are **Variable** ERP products.
   Their variation SKUs (`APB-U002-PRO-SLV`, `APB-U001-PRO-BLK`) already equal the website's, but the
   ERP's lookups send the **main** SKU (`p.sku` in `AppLookupController.php:80` and
   `WarrantyApiController.php:132`): `APB-U002-PRO` / `APB-U001-PRO`, which matches no website product.
   *Pre-launch fix, website only:* AUN App → **Product mapping** → click **Link ERP 64 to … U002 Pro**
   and **Link ERP 62 to … U001 Pro** in section 3 (or type 64 / 62 in section 1's ERP product ID column and
   Save). It writes the same `_aun_erp_product_id` value as the product editor's box; app-api's second
   matching route uses it, exactly. Step A2 is the real fix and makes this link unnecessary.
4. ~~Backfill~~ not needed (no ERP SKU changes).
5. Right after step 3: AUN App → **Product mapping**. U002 Pro and U001 Pro should be gone from the problem list
   (the ERP-id link works at once, no sync needed).

### 5.1 After launch, in this order

Every step is a server change only (app-api, warranty plugin, ERP): **no app rebuild, no Play review.**
Each ships on its own, gets a bench test first and a live check after, and falls back to today's
behaviour when something is missing.

| Step | Change | Effect / what to watch | Removes |
|---|---|---|---|
| **A1** | **One ERP connection** in app-api's own settings: ERP address + warranty key + repair key. Copied from `slb_sync_settings` on upgrade (nothing to retype). slb-erp-sync, warranty plugin, repair tracker and spare parts read it from there, falling back to their old setting when it is empty | Nothing visible. Lowest risk, goes first | app-api depending on the sync plugin's option |
| **A2** | **The ERP sends the SKU of the variation actually sold.** ERP: `app-lookup` and `warranty-serials` add `variation_sku` (`variations.sub_sku` via `tsl.variation_id`); `product_sku` stays unchanged. app-api + slb-erp-sync try `variation_sku` first, then `product_sku` | Works for any Variable product, also two colours under one ERP product, and needs no hand-typed ERP id. Needs an ERP deploy. Other products keep working because `product_sku` is still tried | The ERP-product-ID links from 5.0 step 3 |
| **A3** | **Customer-facing name and content come from WooCommerce, found by SKU, shown live.** New **"App name"** field on each WooCommerce product (owner decision: the website title is long; the app needs just the model name, e.g. "U002 Pro"; fill it only where needed). Name order: App name → WooCommerce title → ERP name → name saved at registration (never blank). Device cards stop using the name frozen at registration | Device cards show the website's model names; fixing a name on the website fixes it on every phone. **Check first:** hidden / discontinued website products must still give their name to owners of those models | Names from the hand-typed model list |
| **A4** | **Registration approves against the ERP live:** serial → dealer sale → not returned → product → dealer, same rules as today. Answers cached. ERP not answering → stays `pending`, the daily sweep retries (nobody wrongly rejected). "Held for review" and the late-date guard stay exactly as they are. `slb_serials` stays for the "registered" flag and the hand-added pre-ERP serials | Faster approvals (no waiting for the sync). Depends on ERP uptime, covered by the retry | The copy deciding approvals |
| **A5** | **SKU and model read live** from the ERP (cached 30 days, a unit's product never changes), not from `slb_serials.product_sku` / `aun_app_devices.product_sku` | The SKU copies can no longer go stale | The SKU copies |
| **A6** | **Hand-typed lists:** the model list (`slb_products`) is no longer a name source (A3); firmware, manuals and Help get linked by SKU / WooCommerce product instead of its row id. Dealers (`slb_distributors`) are filled from ERP contacts in the dealer group, matched by ERP id; existing row ids kept | New models and dealers appear without typing. Each new model still needs its manual / firmware added once | The two hand-made duplicates |
| **A7** | **Retire slb-erp-sync** once nothing reads the `erp_sync` rows. Needs a small ERP list endpoint for the warranty admin's Serials list / search | — | The bridge |
| **A8** ✅ BUILT (= care reminders, ERP section AA + app-api 1.121.1 `AUN_App_Care_Sync`, checked 2026-12-10; deploy pending) | **Ownership register + one maintenance-reminder engine in the ERP.** WordPress reports registrations, transfers, releases and phone changes to an ERP `unit_owners` table (outbox, retries, nightly check). The ERP schedules SMS for dealer customers too and sends each reminder on its due day after re-checking; the app reads that calendar. Full proposal: `AUN-MAINTENANCE-REMINDERS-PROPOSAL.md` | Dealer customers without the app get reminders; returned or transferred units stop getting the old schedule | Ownership known only to WordPress; two reminder engines |

### 5.1a A1–A6 BUILT 2026-12-09 (owner: "do all the changes A1-A6"), deploy pending

| Piece | Version | Upload |
|---|---|---|
| ERP | 3 files (`AppLookupController.php`, `WarrantyApiController.php`, `routes/api.php`), CUSTOMIZATIONS section AB | `aun-erp-single-source.zip`, upload FIRST |
| app-api | **1.122.2** (DB 28; audit, 1.122.0/.1 superseded) | `aun-app-api.zip` |
| Warranty plugin | **3.1.1** | the `.php` file |
| slb-erp-sync | **1.2.1** | `slb-erp-sync.zip` |

Any upload order works (each piece falls back when the other is older); ERP first is cleanest.

**Senior audit (2026-12-09) → 1.122.2 / 3.1.1 / 1.2.1 / ERP AB:**
- ERP not answering: after one request TIMES OUT (≥5 s), the rest of that PHP request gets the error at once for 60 s (`AUN_App_ERP::get`). The daily sweep was up to 200 × 15–30 s; a registration waited up to 3 times. Quick failures never trip it.
- An `erp_live` serial whose dealer or model our lists lack (new dealer before the daily fill) was approved with NO shop/model check (the check skips empty fields). Now: the pull fills the lists from the ERP at once (max every 15 min) and maps again; still unknown → `[HELD FOR REVIEW]` (website + sweep; only under rule "serial + shop"; manual/CSV serials unchanged). The app already says mismatch for a serial without a shop.
- ERP SKU memo: 30 → 7 days, and refreshed by every fresh read (daily direct check, A4 pull) and dropped when the sync corrects a SKU — the 30-day memo wrote the OLD SKU back over a corrected one daily.
- SLB ERP Sync 1.2.1: ERP key + cron secret no longer printed in the page (empty = keep; tick = remove / make a new cron secret); the cron command (contains the secret) behind a click.
- ERP directory endpoint no longer sends dealer mobile numbers; a 404 (ERP not updated) says to upload `aun-erp-single-source.zip`; an http:// ERP address (not local) is warned on the settings card; inactive namesake dealers are not listed under "Not added".
- Tests: `test-audit-1222.php` 33/33 (4 mutations caught), ERP `ss_test` 17/17.
- Known, not changed: the lookups do not filter by ERP `business_id` (one business); the daily sweep takes the oldest 200 waiting first.

What was built, and where it differs from the table above:
- **A1** as planned: AUN App → Settings → *ERP connection* (address, lookup key, dealer group). The
  upgrade copies the values from SLB ERP Sync; an empty box falls back to the old setting per field.
  SLB ERP Sync 1.2.0 shows them read-only ("Managed in AUN App → Settings"). **Not done:** the repair
  tracker and spare parts keep their own address constants (they use other keys anyway); the repair
  tracker already takes its key from app-api.
- **A2** as planned. The website stores the variation SKU in `slb_serials.product_sku` and on direct
  links; the parent SKU is kept beside it for rewards.
- **A3**: "App name" column on AUN App → **Product mapping**, section 1, next to the ERP product ID (owner asked
  for it there, not in the product editor; 1.122.1). Max 40, stored on the product (`_aun_app_name`). Used on the device cards
  (registered and direct). Found by SKU directly, so hidden, private and discontinued products still
  name their owners' units. A rejected registration keeps its typed name.
- **A4**: `slb_pull_serial_from_erp()` in the warranty plugin. A serial not in the Serials list is
  asked of the ERP at registration (website form AND app) and by the daily sweep; a dealer sale that
  was not returned is listed (`source = erp_live`) and the normal rules decide. ERP down → `not_found`,
  retried daily. Held-for-review and the late-date guard unchanged (tested).
- **A5** as planned (`aun_app_sku2_` memo, 30 days); a stale SKU on a direct link is corrected.
- **A6 — CHANGED:** firmware, manuals and Help are **not** re-keyed by SKU. Every row in the model and
  shop lists keeps its id (registrations, serials, the app's `model_id` and all content point at those
  ids). Instead both lists **fill themselves** from the ERP once a day (+ a "Fill now" button under
  ERP connection): new active shops are added, hand-typed ones linked by name, empty addresses filled;
  a new model is added only when a website product has its SKU, named with its App name. Nothing is
  ever renamed or deleted. Setting: *Projector category (ERP)*, default 1. A7 can now be considered
  once A4–A6 have run for some weeks (the fill also creates the ERP-id columns slb-erp-sync used to add).

Tests: ERP `ss_test.php` 16/16 + `care_test.php` 115/115; bench `test-a1-erp-connection` 25/25,
`test-a2-a6-single-source` 52/52 (mutation-checked), all app suites.

**Decided NOT to do (2026-12-09):**
- **Merging `sales-lookup` and `app-lookup`.** They answer different questions: `sales-lookup` finds a
  sale by invoice/ref number, by the contact's alternate number, and finds sales with NO serial typed,
  and returns the address; `app-lookup` needs a serial on the sell line and flags returns. Merging would
  break parts lookups for older sales. Both stay; spare parts just reads the shared address (A1).
- **One key for everything.** Keys stay separate on purpose: the repair key can WRITE (quote answers,
  payments), the lookup keys only read, so one leaked key never opens everything.

### 5.2 Small items to pick up after launch

- ✅ **Bangla home screen** (app-api 1.124.0, 2026-12-10): App Content → each item now has a "Title in
  Bangla" box; a phone showing Bangla (header `X-AUN-Lang: bn`) gets it as `title`, everyone else the
  English one. No app update needed. **Owner:** after uploading, open the two videos and type their
  Bangla titles; the list marks every video/tip still without one ("No Bangla title").
- **ERP housekeeping** (from the ERP notes): rotate the sync secret; set `APP_DEBUG=false`.

**What stays in WordPress by design**, because the ERP does not hold it:
- registrations (a dealer's end customer);
- ownership transfers;
- app accounts and their proven links;
- parts requests.

**What the ERP does not have:**
1. **The inFlow archive** (spare parts' `legacy_sales`, about 5,400 pre-ERP orders). **Owner decision,
   2026-12-09: it stays in WordPress as read-only history.**
2. **Hand-added serials** in `slb_serials` (Paste/CSV) that predate the ERP. These rows stay too. Step A7
   removes only the copied `erp_sync` rows' role, never these.

## 6. Check these on the live site before step A4

- **SLB Warranty → Serials:** how many rows are not `erp_sync` (`source` = manual / csv / empty). These
  are the serials the ERP may not know.
- **Spare Parts → legacy import:** is the inFlow archive loaded, and is it still used?
- **ERP `.env`:** `WARRANTY_API_SECRET`, `REPAIR_TRACK_API_KEY`, `SALES_LOOKUP_API_SECRET` are set and
  different.

## 7. Timing

**None of this is needed for the Play launch** except 5.0. The app talks only to app-api, and app-api's
answers stay the same through every step. Do 5.1 after launch, one step at a time, each with its own
bench test and a live check. A1 is small and safe and goes first. A4 changes how warranty registration
is approved, the most sensitive flow on the site, so it waits until A1–A3 have run cleanly.
