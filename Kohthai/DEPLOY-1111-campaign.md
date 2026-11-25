# Kohthai 11.11: popup banner + sale page

**Offer (already in the social posts):** 10% off every bag · code **KOHTHAI1111** · 11–13 November.

---

## What you are getting

### 1. Popup banner images (for Kohthai Campaign Bar 2.1.0)

Folder: `social\kohthai\campaign-1111\out\`

| Use | English (recommended) | বাংলা |
|---|---|---|
| **Main image** (computers) | `kohthai-1111-popup-en-square.jpg` (1080×1080, 136 KB) | `kohthai-1111-popup-bn-square.jpg` |
| **Phone image** | `kohthai-1111-popup-en-phone.jpg` (1080×1350, 178 KB) | `kohthai-1111-popup-bn-phone.jpg` |

- **Why English:** the rest of the popup (the "Your code" box, the countdown and the button) is
  in English, like the whole site. The বাংলা pair is ready if you would rather match the Bangla posts.
- **Tested in the real popup:** both sizes were checked inside the plugin's own popup.
  - On a 1366×768 laptop the popup is 720px tall, so it fits without scrolling.
  - On a phone it is 716px tall.
- **What the banner shows:** five bags that are in stock today. Three of them have only 1–2 left:
  Versatile (wine), Round Pleated (gold) and Chain Square. If one sells out during the sale, tell me
  and I'll swap in a substitute and re-render. It takes a few minutes.

### 2. Sale page: `kohthai-sale-page.zip` (new plugin, v1.0.0)

**Do you need it? Yes.** It is the single biggest lever on sales for a coupon offer.

Today a customer arrives from a post, goes to /shop/ and sees the full price. Then they have to
remember **KOHTHAI1111** and find the coupon box at checkout. On cash on delivery, a forgotten
code means an angry call or a refused parcel.

The page fixes that:

- **Every bag at the price after the code.** For example ~~৳1,990~~ **৳1,791**, "You save ৳199".
  The price is worked out from the real coupon, so it is always what checkout will charge.
- **The code goes on by itself.**
  - **Buy now** (bags with no colour choice) goes straight to checkout with the code applied.
  - **Choose colour** opens the bag's page, and the code goes on when the bag is added to the cart.
- **A live countdown.** Before 11 Nov it says "Starts in" and the buttons read "From 11 Nov". At
  the end of 13 Nov it switches to "This offer has ended" by itself, even on a cached page.
- **Only bags that can be bought now.**
  - The two backorder-only bags are left out: Elegant Flap and Magnetic Flap.
  - Sold-out colours are not counted. For example, the Tassel bag shows 2 colours, not 3.
- **"Only 2 left" badges, only when true.** A badge appears only if every colour's stock is
  counted and the total is 3 or fewer. Today that is six bags. A stock change clears the cached page.
- **Category chips:** Crossbody · Shoulder · Tote · Clutch · Handbag.
- **Colour dots** on each bag.
- **A trust row in your site's own words:** Cash on delivery, 7-day return "If damaged or not as
  described" (linked to the policy), Ships from Dhaka, and the delivery times.
- **How it works and an FAQ,** plus your WhatsApp number.
- **Design:** chocolate and gold, with a hero picture of the bags on a podium. It is built for
  phones first: 2 bags per row and swipeable chips.
- **Bangla:** add `lang="bn"` for a fully Bangla page.

**Tests:** 59 passed, 0 failed. They ran on my local test site against copies of your real
catalogue (same 19 bags, prices, colours and stock per colour). They include a real cart check:
the ৳4,250 Chain Square got exactly ৳425 off.

**Screenshots:** `Kohthai\_preview\_sale-en-computer.png`, `_sale-en-phone.png` and `_sale-bn-phone.png`.

---

## Setup, in this order

### Now (any day before 10 Nov)

1. **The coupon (skip if it is already done).**
   - Go to WooCommerce → Marketing → Coupons → **KOHTHAI1111**.
   - Set it to **Percentage, 10**.
   - Set **Expiry date: 14 November**. A coupon dies at 00:00 at the *start* of its expiry day,
     so 14 Nov keeps it working all of 13 Nov.
   - Publish it (or schedule it for 11 Nov). If it is not live, the page shows *you* a yellow
     warning box. Customers never see that box.
2. **Install the sale page.**
   - Go to Plugins → Add New → Upload → `kohthai-sale-page.zip` → Activate.
3. **Make the page.**
   - Go to Pages → Add New. Title it **11.11 Sale** and set the address (slug) to **11-11**.
   - Template: **Page - Full Width**.
   - Add a **Shortcode** block containing:
     ```
     [kohthai_sale_page code="KOHTHAI1111" name="11.11" whatsapp="+8801993333496"]
     ```
   - Publish, then **clear the WP Rocket cache**. Check /11-11/ on your phone. It should say
     "Starts in" with a countdown.
4. **Install Kohthai Campaign Bar 2.1.0** (`kohthai-campaign-bar.zip`, from earlier) if it is
   not in yet.
5. **Set up the popup:** Settings → Kohthai Campaign Bar.
   - **Campaign:** On. Start **2026-11-11 00:00**, End **2026-11-13 23:59**. The sale page reads
     these same dates.
   - **Campaign Popup Banner:**
     - Main image: `kohthai-1111-popup-en-square.jpg`
     - Phone image: `kohthai-1111-popup-en-phone.jpg`
     - Link: `/11-11/`
     - Code: `KOHTHAI1111`
     - Button: `Shop the 11.11 sale`
     - Tick **Show the popup**, then **Save** → **Preview on the site**.
   - The popup only opens between those dates, and never on the /11-11/ page itself.

### 10 Nov, 9 PM (when the teaser post goes out)

6. **Add "11.11 Sale" (/11-11/) to the menu.**
   - Not earlier: showing 10% off two weeks ahead makes people wait and freezes normal sales.
   - The teaser post reveals the offer at that moment anyway.

### 14 Nov

7. **Remove the menu link and switch the popup off.** The page itself already says the offer has ended.

---

## Optional

- **Social links.** The 13 Nov "last day" Story's swipe-up link goes to /shop/. The page converts
  better, so I can change it to /11-11/ in Business Suite if you want.
- **Ads.** If you boost a post or run Meta ads pointing at this page, add `exclude="2094"` to the
  shortcode. Meta's ad review reads the landing page, and the Monogram (LV-style) tote is the kind
  of product it flags. Without ads, leave it in: it is in your shop anyway.
- **Other shortcode options:**
  - `sort="price"`: cheapest first. The default is best sellers first.
  - `image="none"`: hides the hero picture.
