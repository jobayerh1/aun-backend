# Complete audit — 2026-12-10 (live: app-api 1.125.1, warranty 3.1.1, slb-erp-sync 1.2.1, ERP AA+AB)

Status key: FIX = fixed in this audit · OWNER = needs the owner · NOTE = known/accepted, explained

## Verified OK (with evidence)
- Upload files = sources (app-api zip, slb-erp-sync zip, ERP single-source zip). Bench runs the exact live code.
- Live: app-api 1.125.1 answering; all 6 ERP endpoints deployed and refuse without key (401); maintenance cron 403 without key.
- No leaks: ERP .env / logs / .git / composer.json = 403; WP debug.log, .git, uploads listing = 403; WP users list = 401.
- FINAL test run after the fixes: all 58 bench test files green (31 main + 27 extra; 4 tests updated for the new, intended behaviour), test-audit-1252 40/40 and proven to fail on the old code; zips byte-identical to source and upgraded on the bench.
- Tests: ERP care 115/115, single source 17/17, repair invoice all; WP main runner 30 suites + 27 more (warranty, spare parts, repair tracker, security, OTP, referrals, promo) — all green except two test-setup issues (below); app 647.
- Login code check: hashed, 6 digits default, 5 tries per code claimed atomically, per-IP wrong-code cap, IP not spoofable (CF ranges).
- Account choice on login = account that PROVED the number; billing phone never trusted.
- Device removal: approved registration = released (never deleted), direct purchase = dismissed + release marker; transfers: atomic accept (pending→accepted), owner re-checked before moving, ERP-down puts it back to pending, SMS link token hashed (HMAC), 48 hex chars.
- Released projector take-over: conditional UPDATE … WHERE status='released' (two people at once cannot both win).
- Care sync ↔ ERP: idempotent event ids; "set" same mobile = unchanged; different = old owner ended; "end" only for the matching mobile.
- ERP daily reminder sender: per-row atomic claim (planned→queued→sending), night window 10:00–20:00, daily cap + catch-up cap, same-text-to-same-number dedupe, owner re-checked right before sending, returned sale ends the owner.
- ERP Sync 1.2.1: cron secret compared with hash_equals and refused when empty; secrets no longer printed on the page; the AUN App connection is never copied into its own option; SKU correction only for the same model.
- Warranty 3.1.1: live ERP pull (A4) adds only an unreturned DEALER sale; unknown shop/model → held for a person, and held registrations are excluded from auto-approval (no re-hold loop); serial column UNIQUE (no duplicate rows).
- Public REST routes (no login): read-only, per-IP capped (events 60/10 min), or a staff-set redirect.
- Repair image proxy: only ERP's already-public /uploads/media images, filename + content-type checked.
- App invoice uploads: random 20-char names; website form 3.x path also random.

## Findings
| # | Sev | Where | Problem | Real-life effect | Status |
|---|-----|-------|---------|------------------|--------|
| 1 | Medium | app-api OTP request() | resend wait + daily caps were read-then-write: parallel requests all passed | a script could send many SMS at once (cost, harassment of one number). PROVEN on the old code: 8 requests at once = 8 SMS; one number got 21 codes/day; connection cap 15 let 20 through | FIX 1.125.2 (race-proof slots in the tries table) |
| 1b | Low | review login verify() | fail counter read-then-write; fixed code never expires | burst guessing of the Play review code | FIX 1.125.2 (40 tries/day, race-proof; Unlock / new code = fresh) |
| 1c | Medium-High (old) | aun-alpha-otp-login (website phone login) verify_otp() + send caps | same read-then-write on the 5 code tries and the daily caps | parallel guesses made guessing a customer's WEBSITE login code realistic | FIX 1.0.4 (uses app-api's race-proof slots; falls back to old counters if app-api is off) |
| 2 | Medium (old) | warranty plugin CF7 path slb_move_cf7_uploaded_file_to_uploads | kept the customer's original file name (IMG_<timestamp>.jpg) in a dated public folder; type checked by name only | old invoices (name/phone/address) guessable by timestamp | FIX 3.1.2 (random name + content check) + one-time "Rename old invoice files" button (SLB Warranty → Settings) — OWNER clicks it after upload |
| 3 | Low (stock) | ERP /install/update | stock UltimatePOS: public update page (runs only when app version > db version) | none day to day | NOTE: run the update yourself right after each ERP upload |
| 4 | Low | app-api care sync wanted() | sent the WP display name for app devices = the phone digits for app-made accounts | ERP owner name overwritten with "01712345678" | FIX 1.125.2 (app profile name, else empty → ERP keeps its own) |
| 8 | Medium | app-api care sync pending_events() | an app projector that simply VANISHED (customer deleted the app account — Play requires the option) was reported to the ERP as "end" | a showroom buyer who deleted the app silently lost their SMS cleaning reminders while still owning the projector | FIX 1.125.2 ("end" only with a release marker or a registration; otherwise the ERP keeps the owner from the sale) |
| 5 | Low | warranty daily sweep | always takes the 100 OLDEST waiting registrations | if >100 never resolve (typos), a newer one whose ERP lookup failed at submit time is never retried by the sweep | NOTE (still retried by the hourly sync event when its serial arrives) |
| 6 | Low | ERP deliver() | a gateway TIMEOUT after Alpha actually accepted → retry | rare duplicate reminder SMS | NOTE |
| 7 | Info | ERP gateway-scheduled SMS | a message handed to Alpha with a future time (≤ 24 h) still goes if the owner changes in that window | one old reminder to the previous owner | NOTE |

## Test-only issues found (not bugs)
- test-otp-ip-cap: Owner Rewards pre-ticks its suggested categories on a first save (by design) — test updated.
- test-aun-otp-login-limits: needs aun-alpha-otp-login active on the bench (covered by test-audit-1252 section E instead).
- Ports of the website login on Breo / Kohthai have the same 1c pattern but no app-api to borrow slots from → NOTE for a later port.

## Owner actions
1. Upload: aun-app-api.zip 1.125.2, AUN Warranty & Registration.php 3.1.2 (single file), aun-alpha-otp-login.zip 1.0.4. Clear WP Rocket cache.
2. SLB Warranty → Settings → "Rename old invoice files": click until it says Finished.
3. NEVER re-upload aun-erp-care-reminders.zip (older AppLookupController + routes would undo A2/A6). Ignore the stale "AUN Warranty & Registration.zip" (13 Nov).
4. Check the shared OTP setting (code length) is still 6.
5. Rotate WARRANTY_API_SECRET and the ERP Sync cron secret (both appeared in a screenshot).
6. After every ERP upload, open /install/update yourself right away.
