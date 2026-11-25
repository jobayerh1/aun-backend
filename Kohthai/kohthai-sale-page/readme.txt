=== Kohthai Sale Page ===
Contributors: kohthai
Tags: woocommerce, sale, campaign, landing page, coupon, countdown
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0

A campaign landing page (e.g. 11.11) in one shortcode.

== Description ==

[kohthai_sale_page code="KOHTHAI1111" name="11.11" whatsapp="+8801993333496"]

* Live countdown (from the Kohthai Campaign Bar's campaign dates, or start="" end="").
* Every bag that can be bought now, at the price AFTER the code, worked out from the
  real WooCommerce coupon, so the page never promises what checkout will not give.
* "Buy now" (bags without colours) goes straight to checkout with the code on.
  "Choose colour" opens the bag's page and the code goes on when it is added to the cart.
* Category chips, colour dots, and "Only N left" only when the stock is really counted.
* Cash on delivery / 7-day return / delivery times, in the site's own wording.
* English, or Bangla with lang="bn".
* WP Rocket safe: own CSS/JS guarded, countdown not delayed, cached page purged when a
  bag's price or stock changes.

Options: lang="bn" · sort="price" (default: best sellers first) · exclude="ID,ID" ·
ids="ID,ID" · categories="slug,slug" · low="3" · image="none" or an attachment ID / URL ·
returns="/returns_refund/"

== Changelog ==

= 1.0.0 =
First release, for 11.11 (2026). Engine ported from AUN Sale Page 1.0.1.
