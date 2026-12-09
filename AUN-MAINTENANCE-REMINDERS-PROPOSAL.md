# Proposal: one maintenance-reminder system, run from the ERP

**For:** AUN / Smart Living Bangladesh · **Date:** 2026-12-09 · **Status:** ✅ BUILT 2026-12-09 (owner: "let's do this"), deploy pending: ERP section AA (`aun-erp-repo/docs/care-reminders-deploy.md`) + app-api **1.121.1** (senior audit 2026-12-10, 12 fixes) · owner decisions in section 6

> **As built (differences from the plan below):**
> - WordPress needs **no hooks** in the warranty plugin or anywhere else. app-api compares state every 10 minutes: approved registrations + app-linked projectors against what the ERP confirmed (`AUN_App_Care_Sync`). Every path (website form, app, spare-parts form, admin edits, transfers, take-overs, releases, existing data) is covered by that one comparison. The warranty plugin (3.0.5, .php and zip identical) sends no care SMS and is unchanged.
> - **A changed phone number = a new owner** (full course). Same person on a new number hears it twice; a new owner is never left untold.
> - The ERP's daily cron runs once a day at a time of the owner's choosing, so the ERP hands Alpha everything due **within the next 24 hours, scheduled for 10:00**. That is the re-check point: at most a day ahead instead of a year.
> - The U002 day-360 catch-up SMS says "Your projector is **over a year old**" (159 characters, one SMS).
> - The app shows a care message once the ERP has sent it, at the time it went (a push follows at the app's daily run).
**Related:** `AUN-ERP-SINGLE-SOURCE-MAP.md` (this becomes step **A8** of that plan)

---

## 1. Summary

Today the ERP sends maintenance SMS only to customers who bought **directly** from AUN. A customer who
bought from a **dealer** gets no SMS, because the ERP only knows the dealer. He gets reminders only if
he uses the AUN Care app. If he registered on the website and never installed the app, he gets nothing.

The cause is structural. **The ERP does not know who owns a unit after a dealer sells it.** That fact
lives only in WordPress, in the warranty registrations, the app accounts and the transfers. Two engines
then calculate reminders separately: the ERP for SMS and app-api for the app.

**Proposal:** make the ERP the record of ownership. Its maintenance engine becomes the only scheduler,
for every unit and every channel.

- WordPress reports every ownership event to the ERP: registration approved, transfer, release,
  phone change. It is reliable, with retries and a nightly check.
- The ERP keeps one **ownership register**: serial → current owner, phone and start date.
- The ERP's maintenance engine schedules from that register and sends each reminder **on its due day**,
  after checking again that it should go: the unit was not returned and the owner was not changed.
- The app no longer calculates reminders. It shows the ERP's schedule and delivers it as a push.

**Result:** every customer gets the right reminders, on the right dates, by SMS and in the app,
whichever way they bought or registered. The ERP can answer "who owns serial X, and what have we
told them?" for any unit.

---

## 2. Findings (checked in code, 2026-12-09)

| # | Finding | Where |
|---|---|---|
| F1 | The ERP schedules SMS only when the sale's contact is an **individual** and the sale is **paid**. Dealer sales are skipped. | `MaintenanceSmsService::handleTransactionIfPaid` |
| F2 | The ERP never learns the end customer of a dealer sale. Registrations, transfers and app accounts live only in WordPress. | warranty plugin, app-api |
| F3 | The app has its **own** reminder engine: the same offsets, recalculated from the registration's purchase date. A push goes only to users with an **active app login**. | app-api `AUN_App_Notices::materialize_maintenance`, `daily_maintenance_run` |
| F4 | The warranty plugin (web portal) has **no** reminders. | `AUN Warranty & Registration.php` 3.0.5 |
| F5 | The ERP hands **all** future SMS, up to day 360, to Alpha the day after the sale. A return, refund, transfer or wrong number cannot stop or redirect them. | `processDueSchedules` (no date filter) + Alpha `schedule` |
| F6 | A customer who installs the app late receives every overdue reminder at once (for example 30, 60 and 90 at month 5). By SMS, a late registrant receives nothing at all, so he never learns that the projector needs care. | `materialize_maintenance` (backdated) |
| F7 | App reminders do not check the registration status: a **rejected** registration still gets them. | same |
| F8 | A dealer saved in the ERP as an *individual* contact would receive the end-customer SMS for every unit they buy. **Checked by the owner 2026-12-09: every dealer is a business contact. Cleared.** | F1 rule |

**What works today:** direct customers get SMS plus app reminders. Dealer customers who use the app
with the same phone number get app reminders. Choosing between the filter and vent programmes already
comes from one place, the ERP's product marker (`MAINT_SMS` / `MAINT_VENT`).

---

## 3. Design principles

1. **One record of ownership: the ERP.** WordPress runs the customer-facing flows (registration form,
   app, transfers) and reports what happened. It does not keep the only copy.
2. **One scheduler.** The reminder calendar is calculated once, in the ERP. Every channel delivers
   from that calendar.
3. **Decide at send time, not at sale time.** A reminder is only *planned* in advance. On its due day
   it is checked again (owner, phone, return status) and only then sent.
4. **Events are never lost.** Each WordPress → ERP report is stored first and retried until the ERP
   confirms it. A nightly check finds any gap that remains.
5. **Fail safe.** If anything is uncertain (unknown owner, returned unit, rejected registration), the
   reminder is not sent. A missed reminder costs less than a wrong one.

---

## 4. Target architecture

```
 WordPress (customer-facing)                         ERP (record of ownership)
 ───────────────────────────                         ─────────────────────────
 Warranty registration approved ─┐                  ┌─ unit_owners  (serial → owner, phone,
 Ownership transfer completed  ──┼─ outbox ──HTTPS─▶│                start date, source, status)
 Device released / removed     ──┤  (retry until    │
 App phone change (proved)     ──┘   ERP confirms)  ├─ Direct / online sale paid ─▶ owner = the buyer
                                                     │
 Nightly reconciliation ◀──── compare ─────────────▶│
                                                     ▼
                                          Maintenance engine (one calendar per unit)
                                          MAINT_SMS 30/60/90 · MAINT_VENT 180/360
                                                     │  on the due day: check again → send
                                   ┌─────────────────┴──────────────────┐
                                   ▼                                    ▼
                          SMS (Alpha, sent that day)         App (push + in-app card)
                                                             via app-api, from the ERP's calendar
```

### 4.1 New in the ERP

| Item | Purpose |
|---|---|
| Table **`unit_owners`**: serial, sell line / transaction, product, owner name, owner phone, start date, source (`direct` / `registration` / `transfer`), status (`active` / `ended`), WordPress reference, timestamps | Who owns each unit **now**, plus the history (an ended row is kept) |
| `POST /api/ownership` (own key, write-only) | Receives ownership events from WordPress. **Idempotent**: the same event twice changes nothing. |
| `GET /api/maintenance/{serial}` (read key) | That unit's reminder calendar and what has been sent, for the app and for support staff |
| Maintenance engine change | Plans reminders from `unit_owners` (both direct and dealer units). Hands an SMS to Alpha **only on its due day**, after re-checking (F5). |

Direct and online sales create their `unit_owners` row automatically when paid (owner = the buyer).
Today's direct-customer behaviour stays as it is.

### 4.2 New in WordPress

| Item | Purpose |
|---|---|
| **Outbox** table + sender (app-api) | Every ownership event is stored first and sent with retries until the ERP confirms it |
| Hooks: registration approved / rejected / released, transfer completed, proved phone change | The only places that create events. The website and app behave the same as today. |
| App reminders read from the ERP calendar | Replaces app-api's own calculation (F3). The app shows and pushes what the ERP planned. |
| Nightly reconciliation + dashboard line | Compares approved registrations with ERP owners and resends anything missing; shows the count on the AUN App dashboard |

---

## 5. Rules for the hard cases

| Situation | Behaviour |
|---|---|
| Dealer customer registers **on the website only**, never installs the app | Becomes the owner in the ERP and gets the **SMS** schedule. **This is the main gap closed.** |
| Same customer later installs the app | The app shows the same calendar and adds push. No second schedule, no duplicates. |
| Registers late (for example month 5) | **Every owner receives the full programme once.** Reminders he missed are sent as a short catch-up course after registration, a week apart; later ones keep their normal date (section 5a). Same number of SMS, so the cost is unchanged. The app shows the same (fixes F6). |
| Registration **rejected** or held for review | No owner in the ERP, so no reminders (fixes F7) |
| Ownership **transferred** | The old owner's remaining reminders stop. The new owner is a new person who has not been told, so he receives the full programme once, with the same catch-up rule (section 5a). |
| Device **released** / removed from the account | Ownership ends and reminders stop |
| Unit **returned or refunded** in the ERP | Checked on the due day: nothing is sent (fixes F5) |
| Customer changes phone (proved by OTP in the app) | The owner's phone is updated and the next reminder goes to the new number |
| Pre-ERP units (inFlow archive) | Out of scope: they are past both programmes. The archive stays read-only in WordPress (owner decision, 2026-12-09). |
| ERP unreachable | WordPress keeps the event in the outbox and retries. Nothing is lost, and reminders follow once the event arrives. |

### 5a. The care course: every owner learns everything, whenever he joins

**Owner requirement (2026-12-09):** a customer who registers late still has to learn how to care for
the projector. Sending nothing because the dates have passed is not acceptable, and the number of SMS
per customer stays the same as today (3 for a filter model, 2 for a U002-family model).

**Rule.** Each owner gets every message of his projector's programme exactly once, in order. Each
message goes out on the **later** of:

1. its normal date (purchase date + 30/60/90, or + 180/360), and
2. the day after the previous message (for the first one, the day after the registration is
   approved), plus a minimum gap: **7 days** between filter messages, **30 days** between vent messages.

All messages go out at 10:00. A customer who registers on time is unaffected, because rule 1 always
wins for him. Direct buyers are unaffected too.

| Customer | Purchase → registered | Message dates (days after purchase) | SMS |
|---|---|---|---|
| A005, on time | day 0 → day 3 | 30 · 60 · 90 (normal) | 3 |
| A005, late | day 0 → **day 150** (month 5) | 151 · 158 · 165 (catch-up course) | 3 |
| A005, partly late | day 0 → day 45 | 46 · 60 · 90 | 3 |
| A005, just before day 90 | day 0 → day 85 | 86 · 93 · 100 | 3 |
| U002 Pro, late | day 0 → day 240 | 241 · 360 | 2 |
| U002 Pro, very late | day 0 → day 400 | 401 · 431 | 2 |
| Second-hand owner (transfer) | from the transfer date | full course, same rule | 3 or 2 |

**Wording.** The three filter SMS already work at any age. Two texts need a version for catch-up:
the U002 day-360 SMS ("Your projector is one year old" → "Your projector is a year or more old"),
and the app's longer texts, which mention "a month now", "six months" and "a year now". In those,
the age line is dropped or replaced by the real age ("Your projector is 5 months old"). Nothing else
changes.

**Existing customers (one-time).** When phase 1 records today's owners, everyone who has not had the
course gets it under the same rule. That is how the information reaches **all** current customers.
Direct customers whose SMS the ERP already sent are marked as done, so nobody gets a message twice.
The first catch-up SMS are spread over several days (for example 150 a day) so support is not flooded
with calls.

**Customers who never register** are invisible to every system. The only ways to reach them are
physical: a small card in the box or a sticker on the projector ("Register for warranty and care
reminders", with a QR code to the registration page and the AUN Care app), and the dealer's handover.
Recommended alongside this work.

---

## 6. Owner decisions (2026-12-09)

1. **Channel: SMS to every owner, plus the app for app users.** Same as direct customers today.
2. **SMS per customer stays as today:** 3 for a filter model, 2 for a U002-family model. The catch-up
   course in 5a sends the same messages, not extra ones.
3. **Late registrations get the full course** (section 5a), not just the most recent message.
4. **No opt-out option.** These are service messages about the customer's own projector. The privacy
   policy should still say that registered owners receive care reminders by SMS.
5. **F8 cleared:** every dealer is a business contact in the ERP.

---

## 7. Delivery plan (after the Play launch)

| Phase | Work | Customer-visible? | Risk |
|---|---|---|---|
| **P1** | ERP `unit_owners` + `POST /api/ownership`. WordPress outbox + hooks. One-time **backfill** of every approved registration and direct sale, with the SMS already sent marked as done. | No, it only records. | Low |
| **P2** | ERP engine plans from `unit_owners` with the care-course rule (5a) and sends **on the due day** with the re-check. Direct sales move onto the same path. Existing owners get their catch-up course, spread over several days. | Dealer customers start receiving SMS | Medium: test on the bench ERP with a test number before going live |
| **P3** | The app reads the ERP calendar (replaces its own engine) and shows each message on the same date as the SMS, with the age-neutral catch-up wording. Rejected and released devices get none. | App and SMS always match | Low |
| **P4** | Nightly reconciliation + dashboard | Admin only | Low |

Each phase ships on its own, gets a bench test first and a live check after, and can be switched back
to today's behaviour.

**ERP contact types (F8):** checked by the owner, every dealer is a business contact. Re-check if a
new dealer is added.

---

## 8. What this does not change

- The registration form, the approval rules, transfers and the app screens stay the same for customers.
- Direct customers keep exactly the reminders they get today.
- The reminder wording stays the same: the filter and vent messages already approved, SMS and app versions.
- The ERP keys stay separate (decided 2026-12-09). The ownership endpoint gets its own write-only key.
