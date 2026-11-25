<?php
/**
 * Two languages without a translation plugin.
 *
 * English lives at /, Bangla at /bn/. The language comes from the URL only —
 * never a cookie — so a page cache can never serve one language's page to a
 * visitor who asked for the other.
 */
defined( 'ABSPATH' ) || exit;

function slgb_strings() {
	static $s = null;
	if ( null === $s ) {
		$s = json_decode( (string) file_get_contents( SLGB_DIR . 'includes/strings.json' ), true );
		if ( ! is_array( $s ) ) {
			$s = array( 'en' => array(), 'bn' => array() );
		}
		foreach ( slgb_extra_strings() as $k => $pair ) {
			$s['en'][ $k ] = $pair[0];
			$s['bn'][ $k ] = $pair[1];
		}
	}
	return $s;
}

/** Strings the live site needs that the design prototype did not. */
function slgb_extra_strings() {
	return array(
		's.done.p'      => array( 'Order <b>{id}</b> · {tk} paid', 'অর্ডার <b>{id}</b> · {tk} পরিশোধিত' ),
		's.done.wait'   => array( 'Confirming your payment…', 'আপনার পেমেন্ট নিশ্চিত করা হচ্ছে…' ),
		's.fail'        => array( 'The payment didn\'t go through', 'পেমেন্ট সম্পন্ন হয়নি' ),
		's.fail.p'      => array( 'Nothing was charged. Your place is held for {m} minutes — try again or pick another method.', 'কোনো টাকা কাটা হয়নি। আপনার জায়গা {m} মিনিট রাখা আছে — আবার চেষ্টা করুন বা অন্য মাধ্যম বেছে নিন।' ),
		's.retry'       => array( 'Try again', 'আবার চেষ্টা করুন' ),
		's.signin'      => array( 'Sign in', 'লগইন' ),
		's.signin.p'    => array( 'Use your mobile number. We\'ll text you a code — no password.', 'মোবাইল নম্বর দিন। আমরা কোড পাঠাব — পাসওয়ার্ড লাগবে না।' ),
		's.code.sent'   => array( 'Code sent', 'কোড পাঠানো হয়েছে' ),
		's.bad.phone'   => array( 'Enter a valid 11-digit mobile number', 'সঠিক ১১ সংখ্যার মোবাইল নম্বর দিন' ),
		's.bad.code'    => array( 'Enter the 6-digit code', '৬ সংখ্যার কোড দিন' ),
		's.need'        => array( 'Please fill in {f}', 'অনুগ্রহ করে {f} পূরণ করুন' ),
		's.signedin'    => array( 'Signed in', 'লগইন হয়েছে' ),
		's.pickup.at'   => array( 'Collect from: {a}', 'যেখান থেকে নেবেন: {a}' ),
		's.later.full'  => array( 'Delivery, after the goal', 'ডেলিভারি, লক্ষ্য পূরণের পর' ),
		'err.generic'   => array( 'Something went wrong. Please try again.', 'কিছু একটা সমস্যা হয়েছে। আবার চেষ্টা করুন।' ),
		'err.net'       => array( 'Connection problem. Check your internet and try again.', 'সংযোগে সমস্যা। ইন্টারনেট দেখে আবার চেষ্টা করুন।' ),
		'err.closed'    => array( 'This deal is no longer taking orders.', 'এই ডিলে আর অর্ডার নেওয়া হচ্ছে না।' ),
		'err.soldout'   => array( 'Only {n} left in this deal.', 'এই ডিলে আর মাত্র {n}টি বাকি।' ),
		'err.max'       => array( 'You can join with up to {n} in this deal.', 'এই ডিলে আপনি সর্বোচ্চ {n}টি নিতে পারবেন।' ),
		'err.pay'       => array( 'Online payment is not switched on yet. Please try again soon.', 'অনলাইন পেমেন্ট এখনো চালু হয়নি। কিছুক্ষণ পর আবার চেষ্টা করুন।' ),
		'err.rate'      => array( 'Too many tries. Please wait a few minutes.', 'অনেকবার চেষ্টা হয়েছে। কয়েক মিনিট অপেক্ষা করুন।' ),
		'err.code'      => array( 'That code is not right, or it has expired.', 'কোডটি সঠিক নয়, অথবা মেয়াদ শেষ।' ),
		'err.sms'       => array( 'We couldn\'t send the SMS. Please try again.', 'এসএমএস পাঠানো যায়নি। আবার চেষ্টা করুন।' ),
		'err.cancel'    => array( 'This order can no longer be cancelled.', 'এই অর্ডার আর বাতিল করা যাবে না।' ),
		'err.notfound'  => array( 'We couldn\'t find an order with that number or phone.', 'এই নম্বর বা ফোনে কোনো অর্ডার পাওয়া যায়নি।' ),
		'cancel.ask'    => array( 'Cancel this order? Every taka you paid goes back to the same account.', 'অর্ডারটি বাতিল করবেন? আপনার দেওয়া প্রতিটি টাকা একই অ্যাকাউন্টে ফেরত যাবে।' ),
		'cancel.done'   => array( 'Cancelled — your refund has started', 'বাতিল হয়েছে — রিফান্ড শুরু হয়েছে' ),
		'o.signin.h'    => array( 'Sign in to see your orders', 'অর্ডার দেখতে লগইন করুন' ),
		'o.empty'       => array( 'You haven\'t joined a deal yet.', 'আপনি এখনো কোনো ডিলে যোগ দেননি।' ),
		'o.empty.b'     => array( 'See live deals', 'চলমান ডিল দেখুন' ),
		'o.signout'     => array( 'Sign out', 'লগআউট' ),
		'o.st.ready'    => array( 'Paid — being ordered', 'পরিশোধিত — অর্ডার হচ্ছে' ),
		'o.st.done'     => array( 'Delivered', 'ডেলিভারি সম্পন্ন' ),
		'o.st.cancel'   => array( 'Cancelled', 'বাতিল' ),
		'o.st.refing'   => array( 'Refund in progress', 'রিফান্ড চলছে' ),
		'o.st.unpaid'   => array( 'Payment not finished', 'পেমেন্ট সম্পন্ন হয়নি' ),
		'o.unpaid.alert'=> array( 'Your payment didn\'t finish, so you haven\'t joined yet.', 'আপনার পেমেন্ট সম্পন্ন হয়নি, তাই এখনো যোগ দেওয়া হয়নি।' ),
		'o.full.alert'  => array( 'You paid in full. If the group price drops further, we refund the difference.', 'আপনি পুরো দাম দিয়েছেন। গ্রুপ দাম আরও কমলে পার্থক্য ফেরত দেব।' ),
		'o.refing.alert'=> array( '<b>{tk}</b> is on its way back to the account you paid with. It usually arrives within 3 working days.', '<b>{tk}</b> যে অ্যাকাউন্ট থেকে দিয়েছেন সেখানে ফেরত যাচ্ছে। সাধারণত ৩ কর্মদিবসের মধ্যে পৌঁছায়।' ),
		'o.refd.alert'  => array( '<b>{tk}</b> was returned to the account you paid with on {date}.', '<b>{tk}</b> {date} তারিখে আপনার অ্যাকাউন্টে ফেরত দেওয়া হয়েছে।' ),
		'o.ready.alert' => array( 'Everything is paid. We\'ll text you at every step.', 'সব টাকা পরিশোধিত। প্রতিটি ধাপে এসএমএস পাঠাব।' ),
		'o.release'     => array( 'Released — balance not paid in time', 'বাকি টাকা সময়মতো না দেওয়ায় জায়গা ছেড়ে দেওয়া হয়েছে' ),
		'o.tl.joinfull' => array( 'Joined and paid in full', 'যোগ দিয়েছেন, পুরো দাম দিয়েছেন' ),
		'o.tl.cancel'   => array( 'You cancelled', 'আপনি বাতিল করেছেন' ),
		'o.tl.diff'     => array( 'Price dropped — difference refunded', 'দাম কমেছে — পার্থক্য ফেরত' ),
		'o.qty'         => array( 'Quantity', 'পরিমাণ' ),
		'o.track'       => array( 'Track', 'ট্র্যাক' ),
		'o.view'        => array( 'Order details', 'অর্ডারের বিস্তারিত' ),
		'trk.none'      => array( 'Not handed to the courier yet. The courier step appears here once it ships from Dhaka.', 'এখনো কুরিয়ারে দেওয়া হয়নি। ঢাকা থেকে পাঠানো হলে কুরিয়ারের ধাপ এখানে দেখাবে।' ),
		'trk.nolive'    => array( 'Live courier updates are not available right now. You can follow the parcel on Pathao.', 'এই মুহূর্তে কুরিয়ারের লাইভ আপডেট পাওয়া যাচ্ছে না। পাঠাও-এ পার্সেলটি দেখতে পারেন।' ),
		'trk.paidpart'  => array( '{tk} paid so far', 'এ পর্যন্ত {tk} পরিশোধিত' ),
		'trk.pickup'    => array( 'Collect from the Smart Living office', 'স্মার্ট লিভিং অফিস থেকে সংগ্রহ' ),
		'c.cancel'      => array( 'Shipment cancelled', 'শিপমেন্ট বাতিল' ),
		'c.fail'        => array( 'Delivery attempt failed — the courier will try again', 'ডেলিভারির চেষ্টা ব্যর্থ — কুরিয়ার আবার চেষ্টা করবে' ),
		'c.return'      => array( 'Returned to us', 'আমাদের কাছে ফেরত' ),
		'r.empty'       => array( 'No requests yet — be the first.', 'এখনো কোনো অনুরোধ নেই — আপনিই প্রথম হোন।' ),
		'r.mine'        => array( 'Your request — waiting for review', 'আপনার অনুরোধ — যাচাইয়ের অপেক্ষায়' ),
		'up.none'       => array( 'Nothing announced yet. Request a product and it could be next.', 'এখনো কিছু ঘোষণা হয়নি। পণ্যের অনুরোধ করুন — পরেরটা হয়তো সেটাই।' ),
		'nf.h'          => array( 'This page doesn\'t exist', 'এই পেজটি নেই' ),
		'nf.p'          => array( 'The link may be old, or the deal may have ended.', 'লিংকটি পুরোনো হতে পারে, অথবা ডিলটি শেষ হয়ে গেছে।' ),
		'deal.ended'    => array( 'This deal has ended', 'এই ডিল শেষ হয়েছে' ),
		'deal.ended.ok' => array( 'It reached its goal with {n} people. Everyone who joined is getting it at {tk}.', '{n} জন নিয়ে লক্ষ্য পূরণ হয়েছে। যোগ দেওয়া সবাই পাচ্ছেন {tk}-এ।' ),
		'deal.ended.no' => array( 'It closed below its goal and everyone was refunded.', 'লক্ষ্যের নিচে বন্ধ হয়েছে, সবাইকে টাকা ফেরত দেওয়া হয়েছে।' ),
		'deal.soon'     => array( 'Opening soon', 'শিগগিরই খুলছে' ),
		'deal.soon.p'   => array( 'Tap Notify me and we\'ll text you the moment it opens.', 'আমাকে জানাবেন চাপুন — খোলার সাথে সাথে এসএমএস পাঠাব।' ),
		'deal.mktsrc'   => array( 'checked on {src}', 'যাচাই: {src}' ),
		'o.tl.ship'     => array( 'Shipped to Bangladesh', 'বাংলাদেশের পথে শিপমেন্ট' ),
		'deal.days'     => array( '{a}–{b} days', '{a}–{b} দিন' ),
		'deal.sample'   => array( 'Sample', 'নমুনা' ),
		'ftr.wa'        => array( 'WhatsApp us', 'হোয়াটসঅ্যাপ করুন' ),
		'ftr.call'      => array( 'Call us', 'কল করুন' ),
		'ftr.mail'      => array( 'Email us', 'ইমেইল করুন' ),
		'ftr.ct'        => array( 'Talk to us', 'যোগাযোগ' ),
		'ftr.pay'       => array( 'Pay securely with', 'নিরাপদ পেমেন্ট' ),
		'ftr.t1'        => array( 'Full refund if a deal fails', 'ডিল না হলে পুরো টাকা ফেরত' ),
		'ftr.t1p'       => array( 'Automatic, to the same account', 'নিজে থেকেই, একই অ্যাকাউন্টে' ),
		'ftr.t2'        => array( 'Secure payments', 'নিরাপদ পেমেন্ট' ),
		'ftr.t2p'       => array( 'bKash, Nagad and cards via SSLCommerz', 'এসএসএলকমার্জে বিকাশ, নগদ ও কার্ড' ),
		'ftr.t3'        => array( 'Track every step', 'প্রতিটি ধাপ ট্র্যাক করুন' ),
		'ftr.t3p'       => array( 'From the supplier to your door', 'সাপ্লায়ার থেকে আপনার দরজা পর্যন্ত' ),
		'ftr.t4'        => array( 'A real company', 'একটি প্রকৃত প্রতিষ্ঠান' ),
		'ftr.t4p'       => array( 'Smart Living Bangladesh, since 2019', 'স্মার্ট লিভিং বাংলাদেশ, ২০১৯ থেকে' ),
		'tk.joined'     => array( '{name} from {city} joined', '{city} থেকে {name} যোগ দিয়েছেন' ),
		'spot.eyebrow'  => array( 'Almost there', 'প্রায় পূর্ণ' ),
		'spot.goal'     => array( 'of the goal', 'লক্ষ্যের' ),
		'spot.more'     => array( 'Only <b>{k} more people</b> needed — then the price is locked for everyone.', 'আর মাত্র <b>{k} জন</b> দরকার — তারপর সবার জন্য দাম নিশ্চিত।' ),
		'spot.share'    => array( 'Share', 'শেয়ার' ),
		'sim.eyebrow'   => array( 'Try it', 'চেষ্টা করে দেখুন' ),
		'sim.h'         => array( 'Slide to see the price fall', 'স্লাইড করুন, দেখুন দাম কমছে' ),
		'sim.p'         => array( 'Every deal has price steps. Drag to add people to "{deal}" and watch the price everyone pays.', 'প্রতিটি ডিলে দামের ধাপ থাকে। "{deal}" ডিলে মানুষ যোগ করতে টানুন, দেখুন সবার দাম কত হয়।' ),
		'sim.people'    => array( 'people joined', 'জন যোগ দিয়েছেন' ),
		'sim.goal'      => array( 'Goal', 'লক্ষ্য' ),
		'sim.step'      => array( 'Next drop', 'পরের ধাপ' ),
		'sim.below'     => array( '<b>{k} more</b> to reach the goal. If the deadline passes first, everyone gets a full refund.', 'লক্ষ্যে পৌঁছাতে আর <b>{k} জন</b>। তার আগে সময় শেষ হলে সবাই পুরো টাকা ফেরত পাবেন।' ),
		'sim.at'        => array( 'Goal reached — <b>everyone</b> pays this, even the first to join.', 'লক্ষ্য পূরণ — প্রথমে যোগ দেওয়া <b>সবাই</b> এই দামেই পাবেন।' ),
		'sim.next'      => array( '{k} more and it drops to <b>{tk}</b>.', 'আর {k} জন হলে দাম নামবে <b>{tk}</b>-এ।' ),
		'sim.best'      => array( 'Lowest price unlocked.', 'সর্বনিম্ন দাম আনলক হয়েছে।' ),
		'sim.wait'      => array( 'Not yet — below the goal', 'এখনো না — লক্ষ্যের নিচে' ),
		'sim.save'      => array( 'Save {tk}', 'সাশ্রয় {tk}' ),
		'all.see'       => array( 'See all deals', 'সব ডিল দেখুন' ),
		'title.deals'   => array( 'All deals', 'সব ডিল' ),
		'all.eyebrow'   => array( 'All deals', 'সব ডিল' ),
		'all.h'         => array( 'Every group deal in one place', 'সব গ্রুপ ডিল এক জায়গায়' ),
		'all.p'         => array( 'Join a live deal, get notified when a new one opens, or see how past deals ended.', 'চলমান ডিলে যোগ দিন, নতুন ডিল খুললে জানুন, অথবা আগের ডিলগুলোর ফলাফল দেখুন।' ),
		'all.live'      => array( 'Live', 'চলমান' ),
		'all.soon'      => array( 'Coming soon', 'শিগগিরই' ),
		'all.ended'     => array( 'Ended', 'শেষ' ),
		'all.none'      => array( 'Nothing here yet.', 'এখানে এখনো কিছু নেই।' ),
		'sort.label'    => array( 'Sort', 'সাজান' ),
		'sort.end'      => array( 'Ending soon', 'শিগগির শেষ' ),
		'sort.save'     => array( 'Biggest saving', 'সবচেয়ে বেশি সাশ্রয়' ),
		'sort.pop'      => array( 'Most joined', 'সবচেয়ে বেশি যোগদান' ),
		'sort.new'      => array( 'Newest', 'নতুন' ),
		'card.fail'     => array( 'Closed below goal', 'লক্ষ্যের নিচে বন্ধ' ),
		'card.closed'   => array( 'Closed {d}', '{d} বন্ধ' ),
		'card.view'     => array( 'See result', 'ফলাফল দেখুন' ),
		's.or.phone'    => array( 'or use your mobile number', 'অথবা মোবাইল নম্বর দিয়ে' ),
		's.confirm.h'   => array( 'Confirm your mobile number', 'মোবাইল নম্বর নিশ্চিত করুন' ),
		's.confirm.p'   => array( 'We text you when the goal is reached, when to pay the rest and about refunds — so we need your number once.', 'লক্ষ্য পূরণ, বাকি টাকা দেওয়া ও রিফান্ডের খবর আমরা এসএমএসে জানাই — তাই একবার আপনার নম্বর দরকার।' ),
		's.resend.in'   => array( 'Resend in {s}s', '{s} সেকেন্ড পরে আবার পাঠান' ),
		's.linked'      => array( 'Mobile number confirmed', 'মোবাইল নম্বর নিশ্চিত হয়েছে' ),
		'err.wait'      => array( 'Please wait {s} seconds before asking for another code.', 'নতুন কোডের জন্য {s} সেকেন্ড অপেক্ষা করুন।' ),
		'err.phone'     => array( 'Please confirm your mobile number first.', 'আগে আপনার মোবাইল নম্বর নিশ্চিত করুন।' ),
		'o.confirm.h'   => array( 'One more step: confirm your mobile number', 'আর এক ধাপ: মোবাইল নম্বর নিশ্চিত করুন' ),
		'sl.unavailable'=> array( 'This sign-in method is not available right now.', 'এই মুহূর্তে এভাবে লগইন করা যাচ্ছে না।' ),
		'sl.throttled'  => array( 'Too many sign-in attempts. Please wait a minute and try again.', 'অনেকবার চেষ্টা হয়েছে। এক মিনিট পর আবার চেষ্টা করুন।' ),
		'sl.cancelled'  => array( 'Sign-in was cancelled.', 'লগইন বাতিল করা হয়েছে।' ),
		'sl.incomplete' => array( 'Sign-in could not be completed. Please try again.', 'লগইন সম্পন্ন হয়নি। আবার চেষ্টা করুন।' ),
		'sl.expired'    => array( 'This sign-in link has expired. Please try again.', 'লগইন লিংকের মেয়াদ শেষ। আবার চেষ্টা করুন।' ),
		'sl.token'      => array( 'We could not verify your account with the provider. Please try again.', 'আপনার অ্যাকাউন্ট যাচাই করা যায়নি। আবার চেষ্টা করুন।' ),
		'sl.profile'    => array( 'We could not read your profile from the provider.', 'আপনার প্রোফাইল পড়া যায়নি।' ),
		'sl.session'    => array( 'Sign-in failed. Please try again.', 'লগইন ব্যর্থ হয়েছে। আবার চেষ্টা করুন।' ),
		'sl.onetap'     => array( 'Google sign-in could not be completed. Please try again.', 'গুগল দিয়ে লগইন সম্পন্ন হয়নি। আবার চেষ্টা করুন।' ),
		'sl.gb_sl_dup'  => array( 'We found more than one account for this profile. Please contact us.', 'এই প্রোফাইলের একাধিক অ্যাকাউন্ট পাওয়া গেছে। আমাদের সাথে যোগাযোগ করুন।' ),
		'sl.gb_sl_admin'=> array( 'Staff accounts must sign in with a password.', 'স্টাফ অ্যাকাউন্টে পাসওয়ার্ড দিয়ে লগইন করতে হয়।' ),
		'sl.gb_sl_noemail' => array( 'Your profile did not share an email address. Please use your mobile number instead.', 'আপনার প্রোফাইল ইমেইল দেয়নি। মোবাইল নম্বর দিয়ে লগইন করুন।' ),
		'sl.gb_sl_exists'  => array( 'An account already uses this email. Please sign in with your mobile number.', 'এই ইমেইলে আগে থেকেই অ্যাকাউন্ট আছে। মোবাইল নম্বর দিয়ে লগইন করুন।' ),
		'sl.gb_sl_noreg'   => array( 'New accounts are switched off right now. Please contact us.', 'এই মুহূর্তে নতুন অ্যাকাউন্ট খোলা বন্ধ। আমাদের সাথে যোগাযোগ করুন।' ),
		'acct.in'       => array( 'Sign in', 'লগইন' ),
		'acct.me'       => array( 'My account', 'আমার অ্যাকাউন্ট' ),
		'tab.me'        => array( 'Account', 'অ্যাকাউন্ট' ),
		'acc.eyebrow'   => array( 'My account', 'আমার অ্যাকাউন্ট' ),
		'acc.hi'        => array( 'Hello, {n}', 'হ্যালো, {n}' ),
		'acc.hi0'       => array( 'Hello!', 'হ্যালো!' ),
		'acc.since'     => array( 'member since {d}', '{d} থেকে সদস্য' ),
		'acc.why.h'     => array( 'One account for every group buy', 'সব গ্রুপ বাইয়ের জন্য একটি অ্যাকাউন্ট' ),
		'acc.why.1'     => array( 'Every deal you joined, in one place', 'আপনার সব ডিল এক জায়গায়' ),
		'acc.why.1p'    => array( 'See the goal, your price and each step to your door.', 'লক্ষ্য, আপনার দাম আর দরজা পর্যন্ত প্রতিটি ধাপ দেখুন।' ),
		'acc.why.2'     => array( 'Pay the rest in one tap', 'এক ট্যাপে বাকি টাকা দিন' ),
		'acc.why.2p'    => array( 'When a goal is reached, your balance is waiting here.', 'লক্ষ্য পূরণ হলে বাকি টাকা এখানেই অপেক্ষা করবে।' ),
		'acc.why.3'     => array( 'Refunds you can follow', 'রিফান্ড দেখতে পাবেন' ),
		'acc.why.3p'    => array( 'If a deal fails, watch your money come back.', 'ডিল না হলে টাকা ফেরতের অবস্থা দেখুন।' ),
		'acc.why.4'     => array( 'Alerts for deals you want', 'যে ডিল চান তার খবর' ),
		'acc.why.4p'    => array( 'Notify me, votes and requests — all saved.', 'নোটিফাই, ভোট আর অনুরোধ — সব সংরক্ষিত।' ),
		'acc.due'       => array( '<b>Pay {tk}</b> for {deal} by <b>{date}</b> to keep your place.', 'জায়গা রাখতে <b>{date}</b>-এর মধ্যে {deal}-এর জন্য <b>{tk} দিন</b>।' ),
		'acc.s.active'  => array( 'Active group buys', 'চলমান গ্রুপ বাই' ),
		'acc.s.held'    => array( 'Paid on active orders', 'চলমান অর্ডারে পরিশোধিত' ),
		'acc.s.saved'   => array( 'Saved vs market price', 'বাজার দামের চেয়ে সাশ্রয়' ),
		'acc.s.ref'     => array( 'Refunded to you', 'আপনাকে ফেরত দেওয়া হয়েছে' ),
		'acc.t.orders'  => array( 'Orders', 'অর্ডার' ),
		'acc.t.alerts'  => array( 'Alerts', 'নোটিফিকেশন' ),
		'acc.t.profile' => array( 'Profile & address', 'প্রোফাইল ও ঠিকানা' ),
		'acc.t.privacy' => array( 'Sign-in & privacy', 'লগইন ও গোপনীয়তা' ),
		'acc.f.all'     => array( 'All', 'সব' ),
		'acc.f.active'  => array( 'Active', 'চলমান' ),
		'acc.f.done'    => array( 'Delivered', 'ডেলিভারি সম্পন্ন' ),
		'acc.f.ended'   => array( 'Refunded & cancelled', 'ফেরত ও বাতিল' ),
		'acc.watch.h'   => array( 'Deals you asked to hear about', 'যে ডিলের খবর চেয়েছেন' ),
		'acc.watch.none'=> array( 'Tap "Notify me" on a coming-soon deal and it shows up here.', 'শিগগিরই আসছে এমন ডিলে "আমাকে জানাবেন" চাপলে এখানে দেখাবে।' ),
		'acc.watch.open'=> array( 'Open now — join before it fills', 'এখন খোলা — পূর্ণ হওয়ার আগে যোগ দিন' ),
		'acc.votes.h'   => array( 'Products you want', 'যে পণ্য চান' ),
		'acc.votes.none'=> array( 'Vote for products on the Requests page.', 'অনুরোধ পেজে পছন্দের পণ্যে ভোট দিন।' ),
		'acc.prof.p'    => array( 'Saved here, filled in for you next time you join.', 'এখানে সংরক্ষিত থাকবে, পরের বার যোগ দিলে নিজেই বসে যাবে।' ),
		'acc.email'     => array( 'Email (optional)', 'ইমেইল (ঐচ্ছিক)' ),
		'acc.email.p'   => array( 'For receipts, if you want them', 'রসিদের জন্য, চাইলে' ),
		'acc.email.bad' => array( 'That email is not valid or is used by another account.', 'ইমেইলটি সঠিক নয় অথবা অন্য অ্যাকাউন্টে ব্যবহৃত।' ),
		'acc.save'      => array( 'Save', 'সংরক্ষণ করুন' ),
		'acc.saved'     => array( 'Saved', 'সংরক্ষিত হয়েছে' ),
		'acc.signin.h'  => array( 'How you sign in', 'যেভাবে লগইন করেন' ),
		'acc.verified'  => array( 'Verified', 'যাচাইকৃত' ),
		'acc.linked'    => array( 'Connected — you can sign in with it', 'যুক্ত — এটি দিয়েও লগইন করতে পারবেন' ),
		'acc.notlinked' => array( 'Not connected. Sign out and use "Continue with" — we will match your mobile number.', 'যুক্ত নয়। লগআউট করে "চালিয়ে যান" ব্যবহার করুন — আমরা আপনার মোবাইল নম্বর মিলিয়ে নেব।' ),
		'acc.on'        => array( 'On', 'চালু' ),
		'acc.priv.h'    => array( 'Privacy', 'গোপনীয়তা' ),
		'acc.pr.name'   => array( 'Show my first name in "joined recently"', '"সম্প্রতি যোগ দিয়েছেন"-এ আমার নাম দেখান' ),
		'acc.pr.name.p' => array( 'Others see e.g. "Nusrat · Dhaka". Off: "Someone · Dhaka".', 'অন্যরা দেখবেন যেমন "নুসরাত · ঢাকা"। বন্ধ থাকলে: "একজন · ঢাকা"।' ),
		'acc.pr.offers' => array( 'SMS me about new deals', 'নতুন ডিলের খবর এসএমএসে দিন' ),
		'acc.pr.offers.p'=> array( 'Order updates always come. Offers only if this is on.', 'অর্ডারের খবর সবসময় আসবে। অফার শুধু এটি চালু থাকলে।' ),
		'acc.del.h'     => array( 'Delete my account', 'আমার অ্যাকাউন্ট মুছুন' ),
		'acc.del.p'     => array( 'We delete it after your open orders are finished, and keep only the payment records the law requires.', 'চলমান অর্ডার শেষ হলে মুছে ফেলব; আইন অনুযায়ী শুধু পেমেন্টের রেকর্ড রাখব।' ),
		'acc.del.b'     => array( 'Ask us to delete it', 'মুছে ফেলার অনুরোধ করুন' ),
		'acc.del.sent'  => array( 'Request sent — we will confirm by SMS', 'অনুরোধ পাঠানো হয়েছে — এসএমএসে নিশ্চিত করব' ),
		'acc.del.ask'   => array( 'Ask us to delete your account?', 'অ্যাকাউন্ট মুছে ফেলার অনুরোধ করবেন?' ),
		'st.joined'     => array( 'Joined', 'যোগদান' ),
		'st.goal'       => array( 'Goal', 'লক্ষ্য' ),
		'st.paid'       => array( 'Paid', 'পরিশোধ' ),
		'st.ordered'    => array( 'Ordered', 'অর্ডার' ),
		'st.way'        => array( 'On the way', 'পথে' ),
		'st.del'        => array( 'Delivered', 'ডেলিভারি' ),
		'st.closed'     => array( 'Deal closed', 'ডিল বন্ধ' ),
		'st.cancelled'  => array( 'Cancelled', 'বাতিল' ),
		'st.released'   => array( 'Released', 'ছেড়ে দেওয়া' ),
		'st.refi'       => array( 'Refund started', 'রিফান্ড শুরু' ),
		'st.refd'       => array( 'Refunded', 'ফেরত সম্পন্ন' ),
		'o.hist'        => array( 'Full history', 'পুরো ইতিহাস' ),
		'o.done.alert'  => array( 'Delivered. Enjoy it — and thank you for buying together.', 'ডেলিভারি সম্পন্ন। উপভোগ করুন — একসাথে কেনার জন্য ধন্যবাদ।' ),
		'trk.mine'      => array( 'Your orders:', 'আপনার অর্ডার:' ),
		'trk.j1'        => array( 'Group buy', 'গ্রুপ বাই' ),
		'trk.j1p'       => array( 'Goal, payment, supplier order, shipping and customs — updated by our team.', 'লক্ষ্য, পেমেন্ট, সাপ্লায়ার অর্ডার, শিপিং ও কাস্টমস — আমাদের টিম হালনাগাদ করে।' ),
		'trk.j2'        => array( 'Courier', 'কুরিয়ার' ),
		'trk.j2p'       => array( 'From Dhaka to your door with Pathao — live status.', 'ঢাকা থেকে আপনার দরজা পর্যন্ত পাঠাও — লাইভ অবস্থা।' ),
		'trk.j3'        => array( 'SMS at every step', 'প্রতিটি ধাপে এসএমএস' ),
		'trk.j3p'       => array( 'You do not need to check — we text you as it moves.', 'বারবার দেখার দরকার নেই — এগোলেই এসএমএস পাঠাই।' ),
		'hs.example'    => array( 'Example', 'উদাহরণ' ),
		'hs.live'       => array( 'Live deal', 'চলমান ডিল' ),
		'hs.ex.title'   => array( 'Wireless earbuds', 'ওয়্যারলেস ইয়ারবাডস' ),
		'hs.dep'        => array( 'Join with {tk} today', 'আজ {tk} দিয়ে যোগ দিন' ),
		'hs.mkt'        => array( 'In the market', 'বাজারে' ),
		'hs.locked'     => array( 'Unlocks at {g} people', '{g} জন হলে আনলক' ),
		'hs.b1'         => array( 'Join with a small deposit', 'অল্প টাকা দিয়ে যোগ দিন' ),
		'hs.b2'         => array( 'Friends join — goal reached', 'বন্ধুরা যোগ দিলেন — লক্ষ্য পূরণ' ),
		'hs.b3'         => array( 'Everyone pays the group price', 'সবাই গ্রুপ দামে পান' ),
		'ask.eyebrow'   => array( 'Coming soon', 'শিগগিরই আসছে' ),
		'ask.h'         => array( 'You choose what we bring next', 'পরের পণ্যটি আপনিই বেছে নিন' ),
		'ask.p'         => array( 'Nothing is announced yet. Tell us what you want to buy — when enough people want it too, we find a supplier and open a group deal.', 'এখনো কিছু ঘোষণা হয়নি। কী কিনতে চান জানান — আরও অনেকে চাইলে আমরা সাপ্লায়ার খুঁজে গ্রুপ ডিল খুলব।' ),
		'ask.s1'        => array( 'Request a product', 'পণ্যের অনুরোধ করুন' ),
		'ask.s2'        => array( 'Others vote for it', 'অন্যরা ভোট দেন' ),
		'ask.s3'        => array( 'We open a deal and text you', 'ডিল খুলে আপনাকে এসএমএস করি' ),
		'ask.see'       => array( 'See what others want', 'অন্যরা কী চান দেখুন' ),
		'hs.how'        => array( 'How group buying works', 'গ্রুপ বাই যেভাবে কাজ করে' ),
		'hs.e1'         => array( 'Wireless earbuds', 'ওয়্যারলেস ইয়ারবাডস' ),
		'hs.e2'         => array( 'Electric kettle', 'ইলেকট্রিক কেটলি' ),
		'hs.e3'         => array( 'Smart watch', 'স্মার্ট ওয়াচ' ),
		'acc.as'        => array( 'Signed in as {n}', '{n} হিসেবে লগইন করা' ),
		'acc.notyou'    => array( 'Not you? Sign out', 'আপনি নন? লগআউট' ),
		'cf.1'          => array( 'When the goal is reached', 'লক্ষ্য পূরণ হলে' ),
		'cf.1p'         => array( 'An SMS the moment your deal goes ahead.', 'ডিল নিশ্চিত হওয়ার সাথে সাথে এসএমএস।' ),
		'cf.2'          => array( 'When to pay the rest', 'কখন বাকি টাকা দেবেন' ),
		'cf.2p'         => array( 'A payment link, and a reminder before the deadline.', 'পেমেন্ট লিংক, আর শেষ সময়ের আগে মনে করিয়ে দেওয়া।' ),
		'cf.3'          => array( 'Refunds', 'রিফান্ড' ),
		'cf.3p'         => array( 'If a deal does not happen — when your money is on its way back.', 'ডিল না হলে — কখন আপনার টাকা ফেরত যাচ্ছে।' ),
		'cf.4'          => array( 'Delivery', 'ডেলিভারি' ),
		'cf.4p'         => array( 'The courier calls this number to bring your order.', 'অর্ডার পৌঁছাতে কুরিয়ার এই নম্বরে ফোন করবে।' ),
		'cf.private'    => array( 'Never shown to other customers. No promotional SMS unless you turn it on.', 'অন্য গ্রাহকরা কখনো দেখবেন না। আপনি চালু না করলে প্রচারমূলক এসএমএস যাবে না।' ),
		'w.rep'         => array( '7-day replacement only', 'শুধু ৭ দিনের রিপ্লেসমেন্ট' ),
		'w.rep.p'       => array( 'Faulty, damaged or not as described on arrival? Replaced or refunded within 7 days. No warranty after that.', 'ত্রুটিপূর্ণ, ভাঙা বা বর্ণনার সাথে অমিল অবস্থায় পৌঁছালে ৭ দিনের মধ্যে বদলে দেওয়া বা টাকা ফেরত। এরপর কোনো ওয়ারেন্টি নেই।' ),
		'rp.btn'        => array( 'Report a problem', 'সমস্যা জানান' ),
		'rp.h'          => array( 'Report a problem', 'সমস্যা জানান' ),
		'rp.p'          => array( 'Tell us what is wrong and add photos. We usually replace or refund within the 7-day cover; during a warranty we repair or replace.', 'কী সমস্যা লিখুন ও ছবি দিন। ৭ দিনের সুরক্ষায় সাধারণত বদলে দিই বা টাকা ফেরত দিই; ওয়ারেন্টির সময় মেরামত বা বদলে দিই।' ),
		'rp.what'       => array( 'What is wrong?', 'কী সমস্যা?' ),
		'rp.t.faulty'   => array( 'Faulty / not working', 'ত্রুটিপূর্ণ / কাজ করছে না' ),
		'rp.t.damaged'  => array( 'Damaged on arrival', 'ভাঙা অবস্থায় পৌঁছেছে' ),
		'rp.t.missing'  => array( 'Missing parts', 'যন্ত্রাংশ নেই' ),
		'rp.t.wrong'    => array( 'Wrong item / not as described', 'ভুল পণ্য / বর্ণনার সাথে মেলে না' ),
		'rp.t.other'    => array( 'Something else', 'অন্য কিছু' ),
		'rp.text'       => array( 'Describe the problem', 'সমস্যাটি লিখুন' ),
		'rp.text.p'     => array( 'What happens, since when, and anything you already tried.', 'কী হচ্ছে, কবে থেকে, আর কী কী চেষ্টা করেছেন।' ),
		'rp.photos'     => array( 'Photos ({n} max)', 'ছবি (সর্বোচ্চ {n}টি)' ),
		'rp.photos.p'   => array( 'Show the problem and the box label. A video? Send it on WhatsApp with your report number.', 'সমস্যা আর বাক্সের লেবেলের ছবি দিন। ভিডিও থাকলে রিপোর্ট নম্বরসহ হোয়াটসঅ্যাপে পাঠান।' ),
		'rp.add'        => array( 'Add photos', 'ছবি যোগ করুন' ),
		'rp.send'       => array( 'Send report', 'রিপোর্ট পাঠান' ),
		'rp.sending'    => array( 'Sending… {p}%', 'পাঠানো হচ্ছে… {p}%' ),
		'rp.done'       => array( 'Report sent', 'রিপোর্ট পাঠানো হয়েছে' ),
		'rp.done.p'     => array( 'Your report number is {n}. We have texted it to you, and our team will contact you soon.', 'আপনার রিপোর্ট নম্বর {n}। এসএমএসেও পাঠিয়েছি, আমাদের টিম শিগগিরই যোগাযোগ করবে।' ),
		'rp.yours'      => array( 'Problem report {n}', 'সমস্যার রিপোর্ট {n}' ),
		'rp.st.new'     => array( 'Received', 'পেয়েছি' ),
		'rp.st.reviewing'=> array( 'We are looking into it', 'দেখছি' ),
		'rp.st.resolved'=> array( 'Resolved', 'সমাধান হয়েছে' ),
		'rp.st.declined'=> array( 'Not covered', 'আওতার বাইরে' ),
		'rp.reply'      => array( 'Our reply', 'আমাদের উত্তর' ),
		'rp.wait'       => array( 'Our team will contact you soon.', 'আমাদের টিম শিগগিরই যোগাযোগ করবে।' ),
		'rp.until7'     => array( 'Faulty or damaged? Report it by {d} for a replacement or refund.', 'ত্রুটিপূর্ণ বা ভাঙা? বদলে নিতে বা টাকা ফেরত পেতে {d}-এর মধ্যে জানান।' ),
		'rp.untilw'     => array( 'Warranty until {d}.', '{d} পর্যন্ত ওয়ারেন্টি।' ),
		'rp.expired'    => array( 'The 7-day cover has ended. For help, call or WhatsApp us.', '৭ দিনের সুরক্ষা শেষ। সাহায্যের জন্য ফোন বা হোয়াটসঅ্যাপ করুন।' ),
		'rp.err.type'   => array( 'Choose what is wrong.', 'কী সমস্যা বেছে নিন।' ),
		'rp.err.text'   => array( 'Please describe the problem in a few words (at least 10 characters).', 'কয়েক কথায় সমস্যাটি লিখুন (অন্তত ১০ অক্ষর)।' ),
		'rp.err.photo'  => array( 'Please add at least one photo.', 'অন্তত একটি ছবি দিন।' ),
		'rp.err.many'   => array( 'Up to {n} photos, please.', 'সর্বোচ্চ {n}টি ছবি দিন।' ),
		'rp.err.big'    => array( 'A photo is too large. Please choose a smaller one.', 'একটি ছবি অনেক বড়। ছোট ছবি দিন।' ),
		'rp.err.kind'   => array( 'Please send photos as JPG, PNG or WebP.', 'ছবি JPG, PNG বা WebP হিসেবে দিন।' ),
		'rp.err.upload' => array( 'A photo did not upload. Please try again.', 'একটি ছবি আপলোড হয়নি। আবার চেষ্টা করুন।' ),
		'rp.err.notdelivered' => array( 'You can report a problem once the order is delivered.', 'অর্ডার ডেলিভারি হওয়ার পর সমস্যা জানাতে পারবেন।' ),
		'rp.err.expired'=> array( 'The time to report a problem on this order has ended. Please call or WhatsApp us.', 'এই অর্ডারে সমস্যা জানানোর সময় শেষ। ফোন বা হোয়াটসঅ্যাপ করুন।' ),
		'rp.err.open'   => array( 'You already have an open report on this order. We will be in touch.', 'এই অর্ডারে আপনার একটি রিপোর্ট চলমান। আমরা যোগাযোগ করব।' ),
		'faq.ask.h'     => array( 'Still have a question?', 'আরও কিছু জানতে চান?' ),
		'faq.ask.p'     => array( 'Message us — a person from our Dhaka team will reply.', 'আমাদের মেসেজ করুন — ঢাকা টিমের একজন উত্তর দেবেন।' ),
		'w.months'      => array( '{m} months', '{m} মাস' ),
		'meta.home'     => array( 'Join group deals with a small deposit. When enough people join, everyone pays the group price — and if the goal isn\'t reached, you get every taka back.', 'অল্প টাকা দিয়ে গ্রুপ ডিলে যোগ দিন। যথেষ্ট মানুষ যোগ দিলে সবাই গ্রুপ দামে পাবেন — লক্ষ্য পূরণ না হলে প্রতিটি টাকা ফেরত।' ),
		'meta.deal'     => array( 'Group price {tk} (market {mkt}). {g} people needed by {date}. Join with {pct}% — full refund if the goal isn\'t reached.', 'গ্রুপ দাম {tk} (বাজারে {mkt})। {date}-এর মধ্যে {g} জন দরকার। {pct}% দিয়ে যোগ দিন — লক্ষ্য পূরণ না হলে পুরো টাকা ফেরত।' ),
		'title.req'     => array( 'Requests', 'অনুরোধ' ),
		'title.track'   => array( 'Track your order', 'অর্ডার ট্র্যাক' ),
		'title.orders'  => array( 'My orders', 'আমার অর্ডার' ),
		'site.name'     => array( 'Smart Living Group Buy', 'স্মার্ট লিভিং গ্রুপ বাই' ),
		'site.tag'      => array( 'Buy together. Pay less.', 'একসাথে কিনুন, কম দামে পান।' ),
	);
}

/** Current language: 'bn' on /bn/ URLs, else 'en'. */
function slgb_lang() {
	if ( isset( $GLOBALS['slgb_lang_force'] ) ) {
		return $GLOBALS['slgb_lang_force'];
	}
	$q = get_query_var( 'slgb_lang' );
	if ( $q ) {
		return 'bn';
	}
	// Before the query is parsed (or in AJAX), look at the request path / an explicit parameter.
	if ( wp_doing_ajax() ) {
		return ( isset( $_REQUEST['lang'] ) && 'bn' === $_REQUEST['lang'] ) ? 'bn' : 'en'; // phpcs:ignore
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore
	$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$rel  = substr( $path, strlen( rtrim( $base, '/' ) ) );
	return preg_match( '#^/bn(/|$)#', $rel ) ? 'bn' : 'en';
}

/** Run a callback with a language forced (SMS links, order pages for a customer's language). */
function slgb_with_lang( $lang, $cb ) {
	$prev                       = isset( $GLOBALS['slgb_lang_force'] ) ? $GLOBALS['slgb_lang_force'] : null;
	$GLOBALS['slgb_lang_force'] = 'bn' === $lang ? 'bn' : 'en';
	$r                          = call_user_func( $cb );
	if ( null === $prev ) {
		unset( $GLOBALS['slgb_lang_force'] );
	} else {
		$GLOBALS['slgb_lang_force'] = $prev;
	}
	return $r;
}

/**
 * Translate. {pct} and {bdays} fill themselves from the deal being shown
 * (set in $GLOBALS['slgb_ctx']) or from the shop defaults.
 */
function slgb_t( $k, $vars = array(), $lang = null ) {
	$lang = $lang ? $lang : slgb_lang();
	$s    = slgb_strings();
	$str  = isset( $s[ $lang ][ $k ] ) ? $s[ $lang ][ $k ] : ( isset( $s['en'][ $k ] ) ? $s['en'][ $k ] : $k );
	if ( false !== strpos( $str, '{pct}' ) && ! isset( $vars['pct'] ) ) {
		$vars['pct'] = slgb_num( isset( $GLOBALS['slgb_ctx']['pct'] ) ? $GLOBALS['slgb_ctx']['pct'] : slgb_opt( 'deposit_pct' ), $lang );
	}
	if ( false !== strpos( $str, '{bdays}' ) && ! isset( $vars['bdays'] ) ) {
		$vars['bdays'] = slgb_num( isset( $GLOBALS['slgb_ctx']['bdays'] ) ? $GLOBALS['slgb_ctx']['bdays'] : slgb_opt( 'balance_days' ), $lang );
	}
	foreach ( $vars as $a => $b ) {
		$str = str_replace( '{' . $a . '}', (string) $b, $str );
	}
	return $str;
}

/** Plain-text version (titles, attributes, SMS). */
function slgb_tt( $k, $vars = array(), $lang = null ) {
	return trim( wp_strip_all_tags( str_replace( '<br>', ' ', slgb_t( $k, $vars, $lang ) ) ) );
}

/** Pick the language half of an {en,bn} pair. */
function slgb_pick( $en, $bn, $lang = null ) {
	$lang = $lang ? $lang : slgb_lang();
	return ( 'bn' === $lang && '' !== trim( (string) $bn ) ) ? $bn : $en;
}

/* ------------------------------------------------------------ URLs */

/** The plugin's own pages (each has a /bn/ twin). */
function slgb_routes() {
	return array( 'deals', 'account', 'requests', 'track', 'orders', 'terms', 'refund', 'warranty', 'delivery', 'privacy' );
}

/** Turn any URL on this site into its /bn/ twin. */
function slgb_bn_url( $url ) {
	$home = home_url( '/' );
	if ( 0 !== strpos( $url, $home ) ) {
		return $url;
	}
	$rel = substr( $url, strlen( $home ) );
	if ( 0 === strpos( $rel, 'bn/' ) || 'bn' === $rel ) {
		return $url;
	}
	return $home . 'bn/' . $rel;
}
function slgb_en_url( $url ) {
	$home = home_url( '/' );
	if ( 0 === strpos( $url, $home . 'bn/' ) ) {
		return $home . substr( $url, strlen( $home . 'bn/' ) );
	}
	if ( rtrim( $url, '/' ) === $home . 'bn' ) {
		return $home;
	}
	return $url;
}

/**
 * URL for a route in a language.
 *   slgb_url( 'home' ), slgb_url( 'deal', $product_id ), slgb_url( 'track' ), slgb_url( 'home', '', 'bn', 'live' )
 */
function slgb_url( $route = 'home', $arg = '', $lang = null, $hash = '' ) {
	$lang = $lang ? $lang : slgb_lang();
	if ( 'deal' === $route ) {
		$url = get_permalink( (int) $arg );
	} elseif ( 'order' === $route ) {
		$url = home_url( '/o/' . $arg . '/' );
	} elseif ( in_array( $route, slgb_routes(), true ) ) {
		$url = home_url( '/' . $route . '/' );
	} else {
		$url = home_url( '/' );
	}
	if ( 'bn' === $lang ) {
		$url = slgb_bn_url( $url );
	}
	return $url . ( $hash ? '#' . $hash : '' );
}
