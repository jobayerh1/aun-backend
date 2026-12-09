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
    # --- words (owner / Whisper caught them) ---
    ("স্মরণ", "শঁরোন", "read 'smaron' (owner 2026-12-03, ep8)"),
    ("দৃ(?:ড়|ঢ়|ঢ়)", "দ্রিড়ো", "দৃঢ় read 'দ্রিত'; one-code-point ড় U+09DC (owner 2026-12-04, ep10)"),
    ("ঋণ", "রিণ", "ঋণ read 'লিন' (Whisper 2026-12-04, ep11); also ঋণের/ঋণও"),
    (WB_L + "নিকটে" + WB_R, "নিকোটে", "read 'নিক্টে' (owner 2026-12-04, ep11)"),
    (WB_L + "দিব না", "দিবো না", "read 'দিবনা' (owner 2026-12-04, ep11)"),
    (WB_L + "বল" + WB_R + r"(?=\s*[,،—])", "বোলো", "imperative বল read 'bɔl'; বলো gave 'বালো', বোলো = 'বোলো' (owner 2026-12-04, ep11)"),
    ("জিহ্‌বা|জিহ্বা", "জিব্‌ভা", "split 'জিহ বা' / 'জিংবা' (Whisper 2026-12-10, ep12)"),
    ("জামানত", "জামানোত", "final o dropped (Whisper 2026-12-10, ep12)"),
    (WB_L + "হাদিসে" + WB_R, "হাদিসএ", "read 'হাদিশে' (owner 2026-12-10, ep12); হাদিসএ = 'হাদিসে' (Whisper हादिसे)"),
    (WB_L + "হাদীসে" + WB_R, "হাদিসএ", "same as above"),
    (WB_L + "যেন" + WB_R, "জ্যানো", "read 'জেন' (owner 2026-12-10, ep12); জ্যানো = standard (Whisper ज्यानो)"),
    # --- names: য between vowels is read as য় (keep standard spelling on screen) ---
    ("হুযাইফা", "হুজাইফা", "read 'হুয়াইফা' (owner, ep1)"),
    ("মীযান", "মীজান", "same য rule (ep7)"),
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
    return text
    # NOTE (ep10): a phrase-FINAL «عَلَيَّ» (shadda-ya) is spoken "ʿalayk" — fix with build_audio's JOIN_NEXT, not here.


def fix(text, voice):
    return fix_ar(text) if voice.startswith("ar-") else fix_bn(text)
