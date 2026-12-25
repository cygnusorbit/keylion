#!/usr/bin/env python3
"""Give a product its own copy of the KeyLion SDK, so another plugin's copy can't replace it.

  python3 bin/prefix-sdk.py <Prefix> <plugin-folder> [--sdk sdk/keylion-sdk.php] [--dry-run]

Renames the SDK class, functions and global, plus every PHP call to them in the folder.
Option and admin-post names ('keylion_sdk_...') do not change, so saved licences are kept.
--sdk first replaces the product's keylion-sdk.php with that file (to update it).
Safe to run again. Changed files are backed up in KeyLion's .patch-backups.
"""
import argparse, os, re, shutil, sys, time

SKIP = {'.git', '.patch-backups', 'vendor', 'node_modules', '_to_delete', 'build', 'dist', 'Claude outputs'}

def rules(prefix):
    low = prefix.lower()
    return [
        (r'\bKeyLion_SDK_Client\b', prefix + '_KeyLion_SDK_Client'),
        (r'\bkeylion_sdk_register\b', low + '_keylion_sdk_register'),
        (r'\bkeylion_sdk_clients\b', low + '_keylion_sdk_clients'),
        (r'\bkeylion_sdk(?=\s*\()', low + '_keylion_sdk'),
        (r'''(['"])keylion_sdk\1''', r'\g<1>' + low + r'_keylion_sdk\g<1>'),
    ]

def read(path):
    with open(path, encoding='utf-8', newline='') as h:
        return h.read()

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('prefix')
    ap.add_argument('folder')
    ap.add_argument('--sdk')
    ap.add_argument('--dry-run', action='store_true')
    a = ap.parse_args()
    if not re.fullmatch(r'[A-Za-z][A-Za-z0-9]*', a.prefix) or a.prefix.lower() == 'keylion':
        sys.exit('Prefix must be letters and digits, unique to the product, and not "KeyLion".')
    root = os.path.abspath(os.path.expanduser(a.folder))
    files = []
    for base, dirs, names in os.walk(root):
        dirs[:] = [d for d in dirs if d not in SKIP]
        files += [os.path.join(base, n) for n in names if n.endswith('.php')]
    sdks = [f for f in files if os.path.basename(f) == 'keylion-sdk.php']
    if len(sdks) != 1:
        sys.exit('Expected one keylion-sdk.php in %s, found %d.' % (root, len(sdks)))
    changes = {}
    for f in files:
        old = read(f)
        new = read(a.sdk) if a.sdk and f == sdks[0] else old
        for pat, rep in rules(a.prefix):
            new = re.sub(pat, rep, new)
        if new != old:
            changes[f] = new
    want = 'class %s_KeyLion_SDK_Client' % a.prefix
    if want not in changes.get(sdks[0], read(sdks[0])):
        sys.exit('The SDK already has another prefix, or is not a KeyLion SDK. No files changed.')
    if not changes:
        print('Already applied.'); return
    here = os.path.dirname(os.path.abspath(__file__))
    backup = os.path.join(here, '..', '.patch-backups', 'sdk-prefix-%s-%s' % (a.prefix, time.strftime('%Y%m%d-%H%M%S')))
    for f, new in changes.items():
        rel = os.path.relpath(f, root)
        print(('Would change ' if a.dry_run else 'Changed ') + rel)
        if a.dry_run:
            continue
        os.makedirs(os.path.dirname(os.path.join(backup, rel)), exist_ok=True)
        shutil.copy2(f, os.path.join(backup, rel))
        with open(f, 'w', encoding='utf-8', newline='') as h:
            h.write(new)

if __name__ == '__main__':
    main()
