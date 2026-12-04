#!/usr/bin/env python3
"""Build a .pot translation template from PHP files. No wp-cli needed (stdlib only).

Usage: python3 bin/make-pot.py [plugin-folder] [text-domain] [output.pot]
Defaults: current plugin folder, domain from the "Text Domain:" header, languages/<domain>.pot.
Reads __(), _e(), _x(), _ex(), _n(), _nx(), esc_html__(), esc_html_e(), esc_html_x(), esc_attr__(), esc_attr_e(), esc_attr_x()
and the plugin header lines, and keeps "translators:" comments.
"""
import os, re, sys, time

# function -> argument roles, in order. t=text, p=plural, c=context, d=domain, n=number
FUNCS = {
    '__': 'td', '_e': 'td', 'esc_html__': 'td', 'esc_html_e': 'td', 'esc_attr__': 'td', 'esc_attr_e': 'td',
    '_x': 'tcd', '_ex': 'tcd', 'esc_html_x': 'tcd', 'esc_attr_x': 'tcd',
    '_n': 'tpnd', '_nx': 'tpncd',
}
SKIP_DIRS = {'.git', '.patch-backups', 'node_modules', 'vendor', 'tests', 'bin', 'metronic-tailwind-html-starter-kit', 'languages'}
CALL = re.compile(r'(?<![\w$>:])(' + '|'.join(sorted(FUNCS, key=len, reverse=True)) + r')\s*\(')


def unquote(tok):
    tok = tok.strip()
    if len(tok) >= 2 and tok[0] == "'" and tok[-1] == "'":
        return re.sub(r"\\([\\'])", r'\1', tok[1:-1])
    if len(tok) >= 2 and tok[0] == '"' and tok[-1] == '"' and '$' not in tok:
        body = tok[1:-1]
        return re.sub(r'\\(["\\$]|n|t)', lambda m: {'n': '\n', 't': '\t'}.get(m.group(1), m.group(1)), body)
    return None


def split_args(src, pos):
    """Return raw argument strings of the call whose '(' ends just before pos."""
    args, depth, cur, i, n = [], 0, [], pos, len(src)
    while i < n:
        ch = src[i]
        if ch in '\'"':
            q, j = ch, i + 1
            while j < n and src[j] != q:
                j += 2 if src[j] == '\\' else 1
            cur.append(src[i:j + 1]); i = j + 1; continue
        if ch in '([{':
            depth += 1
        elif ch in ')]}':
            if depth == 0:
                args.append(''.join(cur)); return args
            depth -= 1
        elif ch == ',' and depth == 0:
            args.append(''.join(cur)); cur = []; i += 1; continue
        cur.append(ch); i += 1
    return args


def esc(s):
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n').replace('\t', '\\t')


def block(label, s):
    if '\n' in s.rstrip('\n') or len(s) > 70:
        lines = s.split('\n')
        out = [label + ' ""']
        for k, part in enumerate(lines):
            out.append('"' + esc(part) + ('\\n' if k < len(lines) - 1 else '') + '"')
        return '\n'.join(out)
    return label + ' "' + esc(s) + '"'


def main():
    root = os.path.abspath(sys.argv[1]) if len(sys.argv) > 1 else os.getcwd()
    domain = sys.argv[2] if len(sys.argv) > 2 else None
    main_file = None
    for f in sorted(os.listdir(root)):
        if f.endswith('.php'):
            head = open(os.path.join(root, f), encoding='utf-8', errors='replace').read(4096)
            if re.search(r'^\s*\*?\s*Plugin Name:', head, re.M):
                main_file, header = f, head
                break
    if not main_file:
        sys.exit('No plugin main file found in ' + root)
    if not domain:
        m = re.search(r'^\s*\*?\s*Text Domain:\s*(\S+)', header, re.M)
        domain = m.group(1) if m else os.path.basename(root)
    out_path = sys.argv[3] if len(sys.argv) > 3 else os.path.join(root, 'languages', domain + '.pot')

    entries = {}  # (ctx, id, plural) -> {refs, comments}

    def add(ctx, mid, plural, ref, comment=''):
        e = entries.setdefault((ctx, mid, plural), {'refs': [], 'comments': []})
        if ref not in e['refs']:
            e['refs'].append(ref)
        if comment and comment not in e['comments']:
            e['comments'].append(comment)

    for key, label in (('Plugin Name', 'Plugin Name of the plugin'), ('Description', 'Description of the plugin'), ('Author', 'Author of the plugin')):
        m = re.search(r'^\s*\*?\s*' + key + r':\s*(.+)$', header, re.M)
        if m:
            add('', m.group(1).strip(), '', main_file, label)

    for dirpath, dirs, files in os.walk(root):
        dirs[:] = sorted(d for d in dirs if d not in SKIP_DIRS)
        for f in sorted(files):
            if not f.endswith('.php'):
                continue
            path = os.path.join(dirpath, f)
            rel = os.path.relpath(path, root)
            src = open(path, encoding='utf-8', errors='replace').read()
            for m in CALL.finditer(src):
                roles = FUNCS[m.group(1)]
                args = split_args(src, m.end())
                if len(args) < len(roles):
                    continue
                vals = {r: unquote(a) for r, a in zip(roles, args)}
                if vals.get('d') != domain or vals.get('t') is None:
                    continue
                if 'p' in roles and vals.get('p') is None:
                    continue
                line = src.count('\n', 0, m.start()) + 1
                # translators comment: the closest comment ending just before the call's line
                comment = ''
                before = src[max(0, m.start() - 600):m.start()]
                found = list(re.finditer(r'/\*\s*translators:\s*(.*?)\*/', before, re.S | re.I))
                if found:
                    tail = before[found[-1].end():]
                    if ';' not in tail and tail.count('\n') <= 2:
                        comment = ' '.join(found[-1].group(1).split())
                add(vals.get('c') or '', vals['t'], vals.get('p') or '', rel + ':' + str(line), comment)

    os.makedirs(os.path.dirname(out_path), exist_ok=True)
    now = time.strftime('%Y-%m-%d %H:%M+0000', time.gmtime())
    name = re.search(r'Plugin Name:\s*(.+)', header)
    ver = re.search(r'^\s*\*?\s*Version:\s*(\S+)', header, re.M)
    lines = [
        '# Copyright (C) ' + time.strftime('%Y') + ' KeyLion',
        '# This file is distributed under the GPL-2.0-or-later.',
        'msgid ""', 'msgstr ""',
        '"Project-Id-Version: %s %s\\n"' % (name.group(1).strip() if name else domain, ver.group(1) if ver else ''),
        '"Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/%s\\n"' % domain,
        '"POT-Creation-Date: %s\\n"' % now,
        '"MIME-Version: 1.0\\n"', '"Content-Type: text/plain; charset=UTF-8\\n"', '"Content-Transfer-Encoding: 8bit\\n"',
        '"Language-Team: LANGUAGE <LL@li.org>\\n"', '"X-Domain: %s\\n"' % domain, '', '',
    ]
    for (ctx, mid, plural), e in sorted(entries.items(), key=lambda kv: (kv[1]['refs'][0], kv[0])):
        for c in e['comments']:
            lines.append('#. ' + c)
        lines.append('#: ' + ' '.join(e['refs']))
        if ctx:
            lines.append(block('msgctxt', ctx))
        lines.append(block('msgid', mid))
        if plural:
            lines.append(block('msgid_plural', plural)); lines.append('msgstr[0] ""'); lines.append('msgstr[1] ""')
        else:
            lines.append('msgstr ""')
        lines.append('')
    with open(out_path, 'w', encoding='utf-8', newline='\n') as fh:
        fh.write('\n'.join(lines))
    print('Wrote %s (%d strings, domain "%s")' % (out_path, len(entries), domain))


if __name__ == '__main__':
    main()
