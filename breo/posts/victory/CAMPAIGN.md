# Breo Bangladesh: বিজয়ের মাসের অফার (Victory Month offer)

**Offer:** 10% off every product + free delivery anywhere in Bangladesh, **Wed 16 Dec 00:00 → Fri 18 Dec 23:59** (Dhaka).
Same price when ordering on WhatsApp/Messenger. Cash on delivery as usual.

| Product | Regular | Offer |
|---|---|---|
| Breo N6 mini | ৳8,290 | **৳7,461** |
| Breo P2 | ৳6,850 | **৳6,165** |
| Breo No.7 | ৳5,950 | **৳5,355** |
| Breo See KE | ৳4,750 | **৳4,275** |

Tone rules: Dec 14 (Martyred Intellectuals Day) = no posts. Dec 16 morning = the tribute only (already booked, 9 AM).
Offer posts use the green/red colours softly, with no flag, martyrs or 1971 imagery next to prices.

---

## Website: two plugins, two separate jobs

| | **Breo Victory Month Offer** (new, temporary) | **Breo Campaign Bar** (already installed) |
|---|---|---|
| Job | Changes the **money**: 10% off prices, ৳0 delivery | Shows the **words and pictures**: top bar, product-page note, "Save ৳X" tags, popup |
| Can the other do it? | It has no bar or popup | It can't make delivery free or change prices by itself |
| What you set up | Nothing. Upload, activate, and remove after 19 Dec | The settings below |

They don't clash: the offer plugin (v1.0.1) stays quiet when the Campaign Bar is installed, so the product page shows one
note, not two. The Campaign Bar's "Save ৳X" tags on product cards switch on by themselves because the products are now on
sale. Bench-tested with both plugins active: 27/27.

### Breo Campaign Bar settings (WP Admin → Breo Campaign Bar)
Set these any day before Dec 15. Nothing shows until the start time.

- **Run the campaign**: ON
- **Timezone**: Asia/Dhaka
- **Starts**: 16 Dec 2026, 12:00 AM
- **Ends**: 18 Dec 2026, 11:59 PM
- **Bar message** (English box):
  `<strong>Victory Month offer</strong> · 10% off every Breo + free delivery across Bangladesh, no code needed. Ends in {countdown}. <a href="/shop/">Shop now</a>`
- **Bar message** (Bangla box):
  `<strong>বিজয়ের মাসের অফার</strong> · সব Breo-তে ১০% ছাড় + সারা দেশে ফ্রি ডেলিভারি, কোনো কোড লাগবে না। শেষ হতে বাকি {countdown}। <a href="/bn/shop/">এখনই কিনুন</a>`
- **Product page note** (English):
  `<strong>Victory Month price</strong> + free delivery. Ends in {countdown}.`
- **Product page note** (Bangla):
  `<strong>বিজয়ের মাসের দাম</strong> + ফ্রি ডেলিভারি। শেষ হতে বাকি {countdown}।`
- **When both are running**: leave on "campaign" (the default)
- **Popup banner**: ON
  - **Banner image** (main) = `out/popup-square.jpg` (1080×1080)
  - **Phone image** = `out/popup-phone.jpg` (1080×1350)
  - Bangla image boxes: leave empty (the art is already in Bangla) or put the same two files in
  - **Tapping it opens**: `/shop/`
  - **Coupon code**: leave EMPTY (no code is needed, the prices already drop)
  - **Button**: "Shop now" / "এখনই কিনুন" (the default)
  - **Countdown**: ON (it counts to the Ends time above)
  - Timing, how often, devices: leave the defaults
- Check it before Dec 16 with the plugin's **Preview** button on that page, and the offer prices with
  `https://breo.bd/?breo_vo_preview=1` while logged in as admin.
- After 19 Dec: switch the campaign and popup OFF (they hide themselves at the end time anyway).

## Owner setup checklist

1. **Install the plugin `breo/breo-victory-offer.zip` (v1.0.1)** any day before Dec 15 (Plugins → Add New → Upload Plugin → Activate), and fill in the Campaign Bar settings above.
   - It does everything automatically at the right minute: 10% off every product (shown with the old price struck out),
     and free delivery at checkout and on the product page. At 19 Dec 00:00 everything goes back by itself.
   - **Do NOT set sale prices or coupons by hand.** Nothing is written to your products.
   - From Dec 15 00:00 to Dec 19 12:00 it stops WP Rocket caching pages, so prices switch exactly at midnight.
     Caching comes back by itself afterwards.
   - Check it before it starts: log in as admin and open any page with `?breo_vo_preview=1` added to the URL
     (e.g. `https://breo.bd/?breo_vo_preview=1`). Customers still see normal prices. `?breo_vo_preview=0` turns
     the preview off.
   - After Dec 19, deactivate and delete it (the dashboard reminds you).
   - Tested on the bench: 25/25 checks (exact start/end second, prices, free delivery, nothing saved to products).
2. **Messenger/WhatsApp FAQ buttons** (Inbox → Automations) show the regular prices. On Dec 16 change the price answer to
   the offer prices + "ফ্রি ডেলিভারি, ১৮ ডিসেম্বর পর্যন্ত", and change it back on Dec 19.
3. **Someone answers every chat within an hour, Dec 15 evening to Dec 18 night.** In November every chat got only
   automated answers and nobody bought. This campaign lives or dies on personal replies.
4. Free delivery costs you the courier fee (৳60 Dhaka / ৳110 outside) on each order.
5. Optional, recommended: boost the Dec 15 Reel for 3 days at about ৳300/day to the audience
   `BR breo.bd visitors 180d` (people who already visited breo.bd). Organic posts reach only ~100 people.

---

## Posting schedule + captions (FB + IG, same text)

Music: Kevin MacLeod tracks, CC BY 3.0, licence read from the Commons API (`music/commons-meta.json`), cut to the beat.

### Tue 15 Dec · 9:00 PM · REEL · `out/v1-announce.mp4` (21 s)
আজ রাত ১২টা থেকে বিজয়ের মাসের অফার 🎉

সব Breo ম্যাসাজারে ১০% ছাড়, সাথে সারা বাংলাদেশে ফ্রি ডেলিভারি। মাত্র ৩ দিন: ১৬–১৮ ডিসেম্বর।

Breo N6 mini ৳৮,২৯০ → ৳৭,৪৬১
Breo P2 ৳৬,৮৫০ → ৳৬,১৬৫
Breo No.7 ৳৫,৯৫০ → ৳৫,৩৫৫
Breo See KE ৳৪,৭৫০ → ৳৪,২৭৫

কোনো কোড লাগবে না · WhatsApp/Messenger-এ অর্ডার করলেও একই দাম · ক্যাশ অন ডেলিভারি
অর্ডার: breo.bd · WhatsApp 01993-333497
🎵 Music: "Pinball Spring" by Kevin MacLeod (incompetech.com), CC BY 3.0
#BreoBangladesh #VictoryDayOffer #বিজয়ের_মাস #Breo #Massager

### Wed 16 Dec · 12:05 AM · STORY (FB + IG) · `out/story-s1.png`
Link sticker → https://breo.bd/ (no caption on stories)

### Wed 16 Dec · 9:00 AM · already booked: Victory Day tribute (no product)

### Wed 16 Dec · 1:00 PM · CAROUSEL (6) · `out/v16-c1.png … v16-c6.png`
বিজয়ের মাসের অফার শুরু হয়ে গেছে 🎉 সোয়াইপ করে দেখুন নতুন দাম 👉

সব Breo-তে ১০% ছাড় + সারা বাংলাদেশে ফ্রি ডেলিভারি, ১৮ ডিসেম্বর রাত ১২টা পর্যন্ত।
১ breo.bd-তে "Buy now" (দাম আগেই কমানো) ২ অথবা WhatsApp/Messenger-এ লিখুন, একই দাম ৩ পণ্য হাতে পেয়ে টাকা দিন

১ বছরের রিপ্লেসমেন্ট ওয়ারেন্টি · অথরাইজড ডিস্ট্রিবিউটর
WhatsApp 01993-333497 · breo.bd
#BreoBangladesh #VictoryDayOffer #Breo #Massager #SelfCare

### Thu 17 Dec · 9:00 PM · REEL · `out/v2-offer-on.mp4` (14 s)
বিজয়ের মাসের অফার চলছে, কাল রাত ১২টায় শেষ ⏳

No.7 ৳৫,৩৫৫ · N6 mini ৳৭,৪৬১ · P2 ৳৬,১৬৫ · See KE ৳৪,২৭৫
সাথে সারা বাংলাদেশে ফ্রি ডেলিভারি · ক্যাশ অন ডেলিভারি

কোনটা নেবেন বুঝছেন না? WhatsApp করুন 01993-333497, আমরা মিলিয়ে দেবো।
অর্ডার: breo.bd
🎵 Music: "Pixel Peeker Polka - faster" by Kevin MacLeod (incompetech.com), CC BY 3.0
#BreoBangladesh #VictoryDayOffer #Breo #Massager #LastChance

### Fri 18 Dec · 12:05 AM · STORY (FB + IG) · `out/story-s2.png`
Link sticker → https://breo.bd/

### Fri 18 Dec · 10:00 AM · REEL · `out/v3-lastday.mp4` (17 s)
আজই শেষ দিন! ⏳ বিজয়ের মাসের অফার শেষ হবে আজ রাত ১২টায়।

১০% ছাড় + ফ্রি ডেলিভারি: N6 mini ৳৭,৪৬১ · P2 ৳৬,১৬৫ · No.7 ৳৫,৩৫৫ · See KE ৳৪,২৭৫
WhatsApp/Messenger-এ অর্ডার করলেও একই দাম · ক্যাশ অন ডেলিভারি

অর্ডার: breo.bd · WhatsApp 01993-333497
🎵 Music: "Funk Game Loop" by Kevin MacLeod (incompetech.com), CC BY 3.0
#BreoBangladesh #VictoryDayOffer #LastDay #Breo #Massager
