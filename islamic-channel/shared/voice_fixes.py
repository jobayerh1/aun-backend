"""সুন্নাহ প্রতিদিন — THE pronunciation fix list for the TTS voices. Every episode's build_audio.py imports this file.

OWNER RULE (2026-12-10): once a pronunciation is fixed it is fixed FOREVER — add it here, never only in one episode.
These are VOICE-ONLY spellings: the on-screen text always keeps the book's spelling.
After adding a fix, rebuild: build_audio.py keys its clip cache on the FIXED text, so changed lines regenerate by themselves.

Each Bangla entry: (pattern, replacement, note). Patterns are regexes; WB marks a Bangla word edge.
"""
import re

WB_L = r"(?<![ঀ-৿])"          # no Bangla letter/sign just before
WB_R = r"(?![ঀ-৿])"           # no Bangla letter/sign just after

BN_FIXES = [
    # --- spelling forms the voice misreads ---
    ("য়", "য়", "two-code-point য় is read 'জ'; one-code-point U+09DF is read right (ep2/3, 2026-11-28)"),
    # ⚠️ the rule above runs FIRST: any later pattern containing য় must spell it য় or it never matches (ep18)
    # --- words (owner / Whisper caught them) ---
    ("স্মরণ", "শঁরোন", "read 'smaron' (owner 2026-12-03, ep8)"),
    ("দৃ(?:ড়|ঢ়|ঢ়)", "দ্রিড়ো", "দৃঢ় read 'দ্রিত'; one-code-point ড় U+09DC (owner 2026-12-04, ep10)"),
    ("ঋণ", "রিণ", "ঋণ read 'লিন' (Whisper 2026-12-04, ep11); also ঋণের/ঋণও"),
    (WB_L + "নিকটে" + WB_R, "নিকোটে", "read 'নিক্টে' (owner 2026-12-04, ep11)"),
    (WB_L + "দিব না", "দিবো না", "read 'দিবনা' (owner 2026-12-04, ep11)"),
    (WB_L + "করব না", "করবো না", "read 'কোর্বনা', final o dropped (Whisper 2026-12-10, ep14)"),
    # ⚠️ LESSON (owner 2026-12-11): Bangla's open vowel ɔ (বলো = bɔlo, সৎ = ʃɔt) is NOT ও. Whisper-bn writes ɔ as আ, which
    # once tricked me into "fixing" it to a closed ও (বোলো, শোৎ) — the owner heard both as wrong. Judge ɔ with Whisper hi:
    # ऑ / short अ = ɔ (right), ओ = closed o (wrong), आ = a (wrong).
    (WB_L + "সৎ", "শৎ", "সৎকাজ/সৎপথ = 'ʃɔt' (Whisper hi शतकाज); the old 'শোৎ' was a closed o (owner 2026-12-11, ep14/21)"),
    (WB_L + "বল" + WB_R + r"(?=\s*[,،—])", "বলো", "imperative বল read 'bɔl' (owner ep11); বলো = 'bɔlo' (Whisper hi बॉलो); the old 'বোলো' was a closed o (owner 2026-12-11, ep14/16)"),
    (WB_L + "জিজ্ঞেস", "জিগ্গেশ", "split 'জিগ্গে স্করলাম' (owner 2026-12-11, ep16); জিগ্গেশ = 'जिग्गेश करलाम'"),
    (WB_L + "অলস", "অলোশ", "অলসতা read 'অল্সতা', middle vowel dropped (owner 2026-12-11, ep17); অলোশতা = 'অলোশ্তা'"),
    (WB_L + "তেত্রিশবার", "তেত্রিশ বার", "⚠️ joined form heard as '30 बार' (তিরিশ!) (owner 2026-12-11, ep20); split = 'ते त्रीश बार'"),
    (WB_L + "সকল" + WB_R, "শকল", "read 'সবকোল/সকো' (owner 2026-12-11, ep21); শকল = 'शकोल' ʃɔkol"),
    # --- Arabic loan words the voice turns s → ʃ: a doubled স্স forces the /s/ (Whisper hi) ---
    (WB_L + "আসমান", "আস্সমান", "read 'আশমান' (owner 2026-12-11, ep19); আস্সমান = 'आसमान'"),
    (WB_L + "সুন্নাহ", "স্সুন্নাহ", "read 'শুন্না' (owner 2026-12-11, ep21); স্সুন্নাহ = 'सुनना'"),
    (WB_L + "সাও\u09dfাব", "স্সাও\u09dfাব", "read 'শাওয়াব' (owner 2026-12-11, ep24); স্সাওয়াব = 'सावाब'. য় written U+09DF (rule order)"),
    ("জিহ্‌বা|জিহ্বা", "জিব্‌ভা", "split 'জিহ বা' / 'জিংবা' (Whisper 2026-12-10, ep12)"),
    ("জামানত", "জামানোত", "final o dropped (Whisper 2026-12-10, ep12)"),
    ("কল্যাণ", "কোল্লাণ", "read 'কলেন/kalyan'; standard = কোল্লান (Whisper कोल्लाने, 2026-12-10, ep13)"),
    (WB_L + "হাদিসে" + WB_R, "হাদিসএ", "read 'হাদিশে' (owner 2026-12-10, ep12); হাদিসএ = 'হাদিসে' (Whisper हादिसे)"),
    (WB_L + "হাদীসে" + WB_R, "হাদিসএ", "same as above"),
    (WB_L + "যেন" + WB_R, "জ্যানো", "read 'জেন' (owner 2026-12-10, ep12); জ্যানো = standard (Whisper ज्यानो)"),
    # --- names: য between vowels is read as য় (keep standard spelling on screen) ---
    ("হুযাইফা", "হুজাইফা", "read 'হুয়াইফা' (owner, ep1)"),
    ("মীযান", "মীজান", "same য rule (ep7)"),
    ("নাযিল", "নাজিল", "read 'নাইল' — same য rule (Whisper 2026-12-10, ep13)"),
    (WB_L + "রিযিক", "রিজিক", "read 'রিইক', the য dropped (Whisper 2026-12-10, ep15)"),
    (WB_L + "দুরূদ" + WB_R, "দুরূদ্", "final দ devoiced to 'দুরুত'; an explicit hasanta keeps the d (Whisper 2026-12-10, ep16)"),
    (WB_L + "কৃপণ", "ক্রিপণ", "কৃপণতা read 'কিপনতা', the r dropped (Whisper 2026-12-10, ep17)"),
    (WB_L + "আত্মীয়", "আত্তীয়", "read as spelled 'আতমিয়'; spoken Bangla is 'আত্তিয়ো' (Whisper 2026-12-10, ep18)"),
    (WB_L + "সংরক্ষণ", "সংরোক্ষণ", "merged into the word before ('হক্ষম্রোখন'); the o keeps the ng (Whisper 2026-12-10, ep18)"),
    (WB_L + "নামায", "নামাজ", "য between vowels read 'নামায়ের' (Whisper 2026-12-10, ep20)"),
    (WB_L + "নিরানব্বই", "নিরানোব্বই", "read 'নিরান ব্বই'; spoken 'নিরানোব্বুই' (Whisper 2026-12-10, ep20)"),
    (WB_L + "আযান", "আজান", "য read as য়: 'আয়ান' (Whisper hi 2026-12-10, ep22)"),
    (WB_L + "ফাযীলাত", "ফাজীলাত", "য dropped: 'ফাইলাত' (Whisper hi 2026-12-10, ep24)"),
]


def fix_bn(text):
    for pat, rep, _ in BN_FIXES:
        text = re.sub(pat, rep, text)
    return text


def fix_ar(text):
    # old placement لاَ / إِلاَّ (marks after the alif) -> marks on the lam, the standard order (same reading) (ep5)
    text = re.sub("لا([َّ]+)", lambda m: "ل" + "".join(sorted(m.group(1), key=lambda c: c != "ّ")) + "ا", text)
    # the book's fatha on the hamzat al-wasl alif of اَللَّهُمَّ: drop for the voice (ep11)
    text = text.replace("اَللَّهُمَّ", "اللَّهُمَّ")
    # a linking damma on a final mim before «اللَّه» (يَهْدِيكُمُ اللَّهُ) loses the m — heard "yahdīku wallāh" (Whisper hi + ar,
    # ep21). Writing the alif as hamzat al-wasl ٱ gives a clear "yahdīkumu-llāhu". Same letters, voice only.
    text = text.replace("مُ اللَّه", "مُ ٱللَّه")
    return text
    # NOTE (ep10): a phrase-FINAL «عَلَيَّ» (shadda-ya) is spoken "ʿalayk" — fix with build_audio's JOIN_NEXT, not here.


def fix(text, voice):
    return fix_ar(text) if voice.startswith("ar-") else fix_bn(text)
