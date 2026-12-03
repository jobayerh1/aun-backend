"""
Build a WordPress plugin zip the conventional way, then PROVE it installs.

    python build-zip.py sl-groupbuy [gb-social-login ...]

Why this exists (2026-10-29): a zip built ad hoc on Windows failed to upgrade on
the live site, although it installed on the bench. Zips from here now always:
  - have one top folder named exactly like the plugin slug
  - contain explicit folder entries and Unix permissions (dirs 755, files 644)
  - use forward slashes only, sorted entries, no junk (.git, caches, OS files, zips)
  - are written to a temp name and renamed only after every check passed
Checks: CRC test, structure, plugin header, php -l on the EXTRACTED copy,
file count vs source, and (when the bench is up) a real WordPress
"Upload plugin -> Replace current with uploaded" upgrade.
"""
import os, sys, stat, time, shutil, zipfile, subprocess, tempfile, urllib.parse, urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
PHP = ['php', '-c', r'C:\Users\Jobayer Hossain\wp-local\php.ini']
BENCH = 'http://127.0.0.1:8080/'
SKIP_DIRS = {'.git', '__pycache__', 'node_modules', '.idea', '.vscode'}
SKIP_FILES = {'.DS_Store', 'Thumbs.db', 'desktop.ini'}


def fail(msg):
    print('  FAIL:', msg)
    sys.exit(1)


def files_of(src):
    out = []
    for root, dirs, files in os.walk(src):
        dirs[:] = sorted(d for d in dirs if d not in SKIP_DIRS)
        for f in sorted(files):
            if f in SKIP_FILES or f.endswith(('.zip', '.pyc', '.log')) or f.startswith('~$'):
                continue
            out.append(os.path.join(root, f))
    return out


def build(slug):
    src = os.path.join(HERE, slug)
    main = os.path.join(src, slug + '.php')
    if not os.path.isfile(main):
        fail(f'{slug}/{slug}.php not found')
    head = open(main, encoding='utf-8').read(4000)
    if 'Plugin Name:' not in head:
        fail('main file has no "Plugin Name:" header')
    version = next((l.split('Version:')[1].strip() for l in head.splitlines() if 'Version:' in l), '?')
    # Only code and docs belong at the top level; anything else is a stray (e.g. a test screenshot).
    allowed = ('.php', '.txt', '.md', '.json')
    stray = [f for f in os.listdir(src) if os.path.isfile(os.path.join(src, f)) and not f.endswith(allowed)]
    if stray:
        fail('stray files at the plugin top level: ' + ', '.join(stray))

    final = os.path.join(HERE, slug + '.zip')
    tmp = final + '.tmp'
    files = files_of(src)
    with zipfile.ZipFile(tmp, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        dirs = set()
        for p in files:
            rel = os.path.relpath(p, HERE).replace(os.sep, '/')
            parts = rel.split('/')[:-1]
            for i in range(1, len(parts) + 1):
                d = '/'.join(parts[:i]) + '/'
                if d not in dirs:
                    dirs.add(d)
                    zi = zipfile.ZipInfo(d, time.localtime()[:6])
                    zi.create_system = 3
                    zi.external_attr = (0o40755 << 16) | 0x10
                    z.writestr(zi, b'')
            mt = max(time.localtime(os.path.getmtime(p))[:6], (1980, 1, 1, 0, 0, 0))
            zi = zipfile.ZipInfo(rel, mt)
            zi.create_system = 3
            zi.external_attr = (0o100644 << 16)
            zi.compress_type = zipfile.ZIP_DEFLATED
            with open(p, 'rb') as fh:
                z.writestr(zi, fh.read())

    # ---- verify ----
    with zipfile.ZipFile(tmp) as z:
        bad = z.testzip()
        if bad:
            fail(f'CRC error in {bad}')
        names = z.namelist()
        tops = {n.split('/')[0] for n in names}
        if tops != {slug}:
            fail(f'top-level folders {tops}, expected only {slug}')
        if any('\\' in n or n.startswith('/') or '..' in n.split('/') for n in names):
            fail('unsafe/backslash path inside zip')
        nfiles = sum(1 for n in names if not n.endswith('/'))
        if nfiles != len(files):
            fail(f'{nfiles} files in zip vs {len(files)} in source')
        ex = tempfile.mkdtemp(prefix='zipcheck-')
        z.extractall(ex)
    lint_errors = []
    for root, _, fs in os.walk(ex):
        for f in fs:
            if f.endswith('.php'):
                r = subprocess.run(PHP + ['-l', os.path.join(root, f)], capture_output=True, text=True)
                if 'No syntax errors' not in r.stdout:
                    lint_errors.append(f + ': ' + (r.stdout + r.stderr).strip()[:200])
    shutil.rmtree(ex, ignore_errors=True)
    if lint_errors:
        fail('PHP lint: ' + '; '.join(lint_errors))

    os.replace(tmp, final)
    print(f'  OK  {slug}.zip  v{version}  {nfiles} files  {os.path.getsize(final)//1024} KB  (CRC, structure, header, php -l)')

    # ---- real WordPress upgrade on the bench, if it is running ----
    try:
        url = BENCH + '?benchupgrade=' + urllib.parse.quote(final.replace('\\', '/'))
        if slug != 'sl-groupbuy':
            url += '&slug=' + slug
        out = urllib.request.urlopen(url, timeout=120).read().decode('utf-8', 'replace')
        if 'RESULT: true' in out:
            print('  OK  WordPress "replace current with uploaded" upgrade succeeded on the bench')
        else:
            fail('bench upgrade did not succeed: ' + ' '.join(out.split())[:300])
    except OSError as e:
        print('  --  bench not running, skipped the live-install check:', e)


if __name__ == '__main__':
    for s in sys.argv[1:] or ['sl-groupbuy']:
        print(s)
        build(s)
