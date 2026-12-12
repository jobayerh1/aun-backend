#!/bin/bash
# Rebuild voice + full render for episodes after a voice_fixes change.
# usage: bash tools/rebuild.sh sample-14-la-hawla:la-hawla sample-16-salawat:salawat ...
cd "$(dirname "$0")/.."
export HF_HUB_OFFLINE=1 PYTHONIOENCODING=utf-8
for pair in "$@"; do
  d=${pair%%:*}; n=${pair##*:}
  echo "===== $d"
  ok=0
  for i in 1 2 3 4 5; do
    if (cd "$d" && timeout 600 python build_audio.py > _build.log 2>&1); then ok=1; break; fi
    echo "  build_audio attempt $i failed: $(tail -1 "$d/_build.log")"; sleep 20
  done
  [ $ok = 1 ] || { echo "  GAVE UP on $d"; continue; }
  grep -E "^total" "$d/_build.log"
  python tools/finish.py "$d" "$n" 2>&1 | grep -v Warning
done
echo "ALL DONE"
