# Smart Living Group Buy — setup guide (v1.7.0)

Site: **groupbuy.smartliving.bd** · Plugin file: `sl-groupbuy.zip`
English lives at `/`, Bangla at `/bn/` — no translation plugin needed (don't install WPML or TranslatePress).

---

## 1. Install (10 minutes, all in WP admin)

1. **Settings → Permalinks** → choose **Post name** → Save.
   *(Deal pages and every `/bn/` page need this. The plugin shows a red notice if it's wrong.)*
2. **Plugins → Add New → Upload Plugin** → `sl-groupbuy.zip` → Install → **Activate**.
   *(WooCommerce must already be active — it is.)*
3. A new **Group Buy** menu appears in the admin sidebar.
4. **WooCommerce → Settings → General** → Currency **Bangladeshi taka (৳)**, store country **Bangladesh — Dhaka**.
5. **WooCommerce → Settings → Site visibility**: leave on **Coming soon** while you set up.
   When you're ready to open the site to the public, switch it to **Live**.
   *(While it says Coming soon, visitors see a placeholder, not the deals — that's expected.)*

You don't need any theme setting: the plugin draws every page itself.

## 2. Group Buy → Settings

| Section | What to enter | When |
|---|---|---|
| Payments — SSLCommerz | **Nothing — leave empty.** Group Buy uses the store ID, password and *Test mode* you enter in the official SSLCommerz plugin (**WooCommerce → Settings → Payments → SSLCommerz**). Fill these only to send group-buy money to a *different* SSLCommerz store | — |
| SMS | sms.net.bd API key (+ sender ID if you have one) | Before launch — sign-in codes are SMS |
| Pathao | Only if the official Pathao plugin is **not** installed | Before the first delivery |
| Deal defaults | Deposit %, balance days, delivery fees, pickup address | Once |
| Contact | **WhatsApp number** (mobile, e.g. 01XXXXXXXXX), support email (pre-filled **groupbuy@smartliving.bd**), Facebook page link. They appear only as *WhatsApp us / Call us / Email us / Facebook* buttons — the number and address are never printed, and the email isn't in the page source (spam bots can't harvest it) | Before launch |
| Payment methods image | Upload SSLCommerz's "Pay with" banner to **Media**, copy its link, paste it here — it shows at the bottom of the footer | Any time |
| Banners | Optional: your own headline / image / link for the 3 homepage slides | Any time |

At the bottom, **Health** shows a ✅/❌ for payments, SMS, Pathao and the deal clock.

**Tell SSLCommerz two things** (email their support from your merchant panel):
- the **IPN URL** shown in Health (`…/wc-api/slgb_ssl_ipn/`) — the safety net if a customer closes the tab after paying;
- your **server's public IP**, to whitelist for the **refund API**. Without it, automatic refunds fail and you'd have to refund by hand in their panel.

⚠️ **Legal note on the deposit.** Bangladesh's Digital Commerce Guidelines cap advance payment at **10%** for goods not yet in stock, unless the money is held by an approved escrow until delivery. Ask SSLCommerz whether your account can hold payments that way. If not, set the deposit to **10%** (Settings → Deal defaults, or per deal).

## 2b. Sign-in: phone code + Google / Facebook

**Phone code (built in).** Customers sign in with their mobile number and a 6-digit SMS code — no password. It uses your sms.net.bd key: either in Group Buy → Settings → SMS, or install the **official Alpha SMS plugin** on this site and save the key there once (Group Buy reads it). The AUN *OTP login add-on* is **not** needed here — it adds codes to WooCommerce's login form, which this site never shows.

**Google / Facebook — separate plugin `gb-social-login.zip` ("Group Buy Social Login").** Same engine as the AUN/Kohthai social login, renamed for this site.
1. Plugins → Add New → Upload → `gb-social-login.zip` → Activate.
2. **Settings → Group Buy Social Login** shows the two exact redirect URLs:
   - `https://groupbuy.smartliving.bd/?gb_sl=callback&p=google`
   - `https://groupbuy.smartliving.bd/?gb_sl=callback&p=facebook`
3. **Google:** Google Cloud Console → APIs & Services → Credentials → OAuth client (Web application). Add `https://groupbuy.smartliving.bd` under *Authorized JavaScript origins* (needed for Google's own button) and the Google URL above under *Authorized redirect URIs*. Paste the Client ID + secret, tick *Enable Google*.
4. **Facebook:** developers.facebook.com → your app → Facebook Login → Settings → add the Facebook URL above to *Valid OAuth Redirect URIs*; App settings → Basic → add `groupbuy.smartliving.bd` to *App domains*. Paste App ID + secret, tick *Enable Facebook*.
5. Press each **Test** link on that settings page — it runs the whole sign-in and reports what happened, without creating an account.

How it behaves: the buttons appear in Group Buy's sign-in panel (Join, My orders, votes, requests). The first time someone uses Google/Facebook, Group Buy asks for their **mobile number once** (code by SMS) — goal, balance and refund messages all go by SMS. If that number already belongs to an account (they joined by phone before), they are signed into **that** account and their Google/Facebook is linked to it, so either way in lands in the same place. Staff accounts can never be entered by phone code or social login.

### About the official SSLCommerz plugin

Keep it installed and active — Group Buy reads its saved store ID, password and Test mode, so you enter them in one place.
It is only a checkout payment method, and this site has no checkout, so it never takes group-buy payments itself; Group Buy runs the deposit, balance and automatic refunds (the official plugin has no refund feature).
If your SSLCommerz merchant panel sends payment notices (IPN) to the official plugin's address, Group Buy picks out its own notices there first, so they can't create stray orders.

## 3. Exact deadlines (recommended)

WordPress only "ticks" when someone visits. For deals to close on time, add one cron job in **cPanel → Cron Jobs**, every 5 minutes:

```
wget -q -O - https://groupbuy.smartliving.bd/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

## 4. Create a deal

**Group Buy → Add a deal** (it's a normal WooCommerce product with a **Group deal** tab):

1. Title, description, photos (first photo = cover; gallery photos become thumbnails), product category.
2. **Group deal** tab:
   - **Price steps** — row 1 is the goal. "Discount if 100 people join" = one row: *100 people → ৳2,290*. Add rows only if the price should fall further for everyone (e.g. 200 → ৳2,090).
   - **Market price** + where you checked it (shown struck through — use a real, current price).
   - **Deadline** (Bangladesh time), **Deposit**, **Balance due within**, **Max per person**, **Total units** (0 = no limit), **Auto-extend** (48 h once if at 80%+).
   - **Coming soon** — shows the deal with a "Notify me" button; untick later to open it (everyone waiting gets an SMS).
   - Delivery estimate, delivery fees (blank = shop default), **warranty type / months / service location**. Three warranty types:
     - **Smart Living warranty**: we repair or replace for the months you enter.
     - **Brand warranty**: the brand's service centre handles it for the months you enter.
     - **7-day replacement only**: no warranty after the first 7 days. Deals saved earlier as "No warranty" now show as this type.

     Every deal also has the 7-day cover: faulty, damaged or not as described on arrival → replace or refund.
   - **Title, key features and description in Bangla** for the /bn/ page.
3. **Publish.**

## 5. What happens on its own

| Event | What the site does |
|---|---|
| Customer joins | Pays deposit (or full) on SSLCommerz → order **Joined – waiting for goal** → SMS |
| Customer cancels before the goal | Full refund through SSLCommerz, automatically |
| Deadline, goal reached | Price locks at the best step reached → deposit payers get an SMS with a pay link (**Balance due**); full payers are confirmed, and refunded the difference if the price dropped |
| Deadline, goal missed | Every payment refunded automatically (or extended 48 h once if Auto-extend and 80%+) |
| Balance not paid in time | Reminder 24 h before → place released, deposit refunded (or kept — Settings) |
| Refunds | Tracked until SSLCommerz confirms them; customer gets "Refund complete" SMS. A refund SSLCommerz rejects is flagged on the dashboard + emailed to you |

## 6. Fulfilling a successful deal

Open the deal → **Group deal — status** box (right side) → **Move to stage**: Ordered → Shipped → Customs cleared → Arrived in Dhaka → Handed to courier → Completed. Add an optional note ("Ship left Shenzhen 2 Nov"). Paid customers get an SMS and their order + tracking pages update. **Completed** marks every paid order delivered.

Per order, when the parcel is booked: open the order → **Shipment tracking** box (right side) → tracking number + courier (Pathao is the default; it shows live status) → **Update**. The customer gets the SMS "on its way, tracking ID …", plus an email if they signed in with Google/Facebook. If the Pathao plugin fills the ID for you, moving the deal to **Handed to courier** sends the same message.

**Leave the order as "Paid – to order" while it travels.** Set it to **Completed** only when it is delivered, either per order or for the whole deal with the *Completed* stage. That sends the "delivered" SMS and starts the 7-day problem-report window. You do **not** need the *Advanced Shipment Tracking* plugin here: it renames Completed to "Shipped", which would start the 7-day window on dispatch day. Our box reads its tracking numbers if it is ever installed.

### SMS and emails — who sends what

- **Group Buy sends every customer SMS.** The full list is in **Group Buy → Settings → SMS messages**, where you can edit each one in English and optionally add Bangla. A Bangla SMS costs about 2–3× more, so leave it empty to send English.
- Use **Send a test SMS** under that list to check delivery.
- **In Alpha SMS → Settings, keep only the API key and sender ID.** Turn **every** "Notify Customer" and "Notify Admin on New Order" switch **off**, including *On Order Processing*. Those switches would text a second, generic message with the full price even when only a deposit was paid. Group Buy shows a warning while any of them is on.
- **WooCommerce emails** only reach customers with a real email address (Google/Facebook sign-ins; phone-only customers have none). Keep WooCommerce's **Completed order** email on: it works as a receipt. The plugin itself turns off WooCommerce's "refunded order" email for group-buy orders, because it would read a deposit refund as a confusing "partial refund"; the SMS covers it. WooCommerce's "New order" email does not fire for group-buy joins. You get your own emails when a deal **reaches or misses its goal**, when a refund fails, and when a problem is reported.
- **Reports:** WooCommerce → Analytics counts orders at their full price. Under Analytics → Settings → *Excluded statuses*, add **Joined – waiting for goal**, **Balance due** and **Refund in progress**, so only paid deals count as sales.

## 7. Requests

Customer requests land in **Group Buy → Requests** as *Pending*. Publish the ones you want people to vote on; set **Public status** to *Deal planned* / *Deal is live* (and link the deal) as they progress.

## 7b. Problem reports (v1.6.0)

On a **delivered** order, customers see **Report a problem** in their account. They pick what's wrong, describe it, and add up to 5 photos.
- **When they can report:** within 7 days of delivery, and after that for as long as the deal's warranty lasts. Only one open report per order at a time.
- **Delivery date:** the 7 days count from when the order becomes **Completed** (stage *Completed*, or marking the order Completed yourself). An order that never reaches Completed can't be reported, so always finish the stages.
- **You are told 3 ways:**
  - a red **Problem reports** counter in the admin top bar;
  - a bubble on **Group Buy → Problem reports**;
  - an email to the address in Settings, with photo links.

  The customer gets an SMS with the report number (R-123), and a note is added to the order.
- **Handle it:** open the report (it moves to *Reviewing* when you first open it) → **Decision** box: status, what you did, a message to the customer (shown in their account; tick *Also text it* to SMS it) → Save. Refunds are still made from the order screen (Refund → via SSLCommerz).
- **Photos:** shrunk in the customer's browser, then converted on the server to WebP (max 1600 px, usually 50–150 KB each). They're stored in `wp-content/uploads/slgb-reports/`, outside the Media Library, with random names. Deleting a report permanently deletes its photos.

## 8. Test before launch (sandbox)

1. **WooCommerce → Payments → SSLCommerz**: tick **Test mode**, enter the sandbox store ID/password. Group Buy → Settings → Health should say *using the store from the SSLCommerz plugin — TEST MODE*. Add the SMS key.
2. Make a cheap test deal (goal 2, deadline in 30 minutes), mark it **Sample / test deal**.
3. From your phone: join with the deposit (sandbox card/bKash test numbers from SSLCommerz) → you get the SMS and see the order.
4. Join from a second number; wait for the deadline (or tick **Close the deal now**) → balance SMS → pay it.
5. Make another test deal that fails → check both refunds arrive (Health must show the refund IP was whitelisted).
6. Delete the test deals. In **WooCommerce → Payments → SSLCommerz** untick **Test mode** and enter the live store ID/password (Health now says *LIVE*). Site visibility → **Live**.

## 9. Pages the plugin provides

`/` · `/deals/` (all deals: Live / Coming soon / Ended, filter + sort; `/deal/` redirects here) · `/deal/{name}/` · `/requests/` · `/track/` · `/orders/` · `/terms/` · `/refund/` · `/warranty/` · `/delivery/` · `/privacy/` — and all of them again under `/bn/`.
Shop, cart, checkout and my-account pages redirect to these. Policies are written in English and Bangla (Bangla is legally required); deposit %, balance days and delivery fees in them follow your Settings.

## Notes

- Page caching (LiteSpeed / Cloudflare) is safe: counts and prices refresh live on every page, and account/order pages are never cached.
- Customers sign in with phone + SMS code only; staff accounts can never be signed into that way.
- Tagline for Settings → General: **Buy together. Pay less.**
