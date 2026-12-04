import os
import re
import subprocess
import sys
from pathlib import Path

UPDATED = []  # files whose version was synced

# ----------------------------------------------------------------------
# 1. PARSE ARGUMENTS (Commit message & Version)
# ----------------------------------------------------------------------
default_msg = "KeyLion update"
default_ver = None  # None = bump patch of the current plugin version

commit_msg = default_msg
target_version = default_ver

version_pattern = re.compile(r"^v?(\d+\.\d+(?:\.\d+)?)$")
args = [a.strip().strip("\u201c\u201d\"'") for a in sys.argv[1:] if a.strip()]

# Version = last argument that looks like a version; everything else = commit message
version_idx = next(
    (i for i in range(len(args) - 1, -1, -1) if version_pattern.match(args[i])),
    None,
)
if version_idx is not None:
    target_version = version_pattern.match(args[version_idx]).group(1)
    args.pop(version_idx)
if args:
    commit_msg = " ".join(args)

repo_dir = Path(__file__).resolve().parent.parent
if not (repo_dir / "keylion.php").exists():
    repo_dir = Path.home() / "Desktop" / "keylion"
plugin_file = repo_dir / "keylion.php"
readme_file = repo_dir / "readme.txt"

if target_version is None:
    _m = None
    if plugin_file.exists():
        _m = re.search(r'\*\s*Version:\s*(\d+\.\d+\.)(\d+)',
                       plugin_file.read_text(encoding="utf-8"), re.IGNORECASE)
    target_version = f"{_m.group(1)}{int(_m.group(2)) + 1:0{len(_m.group(2))}d}" if _m else "0.1.01"

target_version = target_version.lstrip("v")
tag_name = f"working-stable-v{target_version}"
branch_backup = f"backup/{tag_name}"

print(f"=== [KEYLION] SYNCHRONIZING TO VERSION {target_version} ===")
print(f"=== [KEYLION] COMMIT MESSAGE: '{commit_msg}' ===")

# ----------------------------------------------------------------------
# 2. UPDATE keylion.php
# ----------------------------------------------------------------------
if not plugin_file.exists():
    print(f"[ERROR] Plugin file not found: {plugin_file}")
    sys.exit(1)

php_content = plugin_file.read_text(encoding="utf-8")
php_content = re.sub(
    r'(\*\s*Version:\s*)[^\r\n]+',
    rf'\g<1>{target_version}',
    php_content,
    flags=re.IGNORECASE
)
php_content = re.sub(
    r"(define\(\s*['\"]KEYLION_VERSION['\"]\s*,\s*['\"])[^'\"]+(['\"]\s*\);)",
    rf'\g<1>{target_version}\2',
    php_content
)
plugin_file.write_text(php_content, encoding="utf-8")
UPDATED.append("keylion.php")
print(f"[UPDATED] keylion.php -> {target_version}")

# ----------------------------------------------------------------------
# 3. UPDATE readme.txt
# ----------------------------------------------------------------------
if readme_file.exists():
    r_content = readme_file.read_text(encoding="utf-8")
    r_content = re.sub(
        r'(Stable tag:\s*)[^\r\n]+',
        rf'\g<1>{target_version}',
        r_content,
        flags=re.IGNORECASE
    )
    if f"= {target_version} =" not in r_content and "== Changelog ==" in r_content:
        r_content = r_content.replace(
            "== Changelog ==\n",
            f"== Changelog ==\n\n= {target_version} =\n* {commit_msg}\n",
            1,
        )
    readme_file.write_text(r_content, encoding="utf-8")
    UPDATED.append("readme.txt")
    print(f"[UPDATED] readme.txt -> {target_version}")
else:
    print("[WARNING] readme.txt not found, skipping.")

# ----------------------------------------------------------------------
# 4. GIT AUTOMATION PIPELINE
# ----------------------------------------------------------------------
def run_git(cmd_args, allow_fail=False):
    res = subprocess.run(["git"] + cmd_args, cwd=repo_dir, capture_output=True, text=True)
    if res.returncode != 0 and not allow_fail:
        print(f"[GIT ERROR] Command 'git {' '.join(cmd_args)}' failed:\n{res.stderr.strip() or res.stdout.strip()}")
        sys.exit(1)
    return res

print("\n=== [KEYLION] RUNNING REPOSITORY PIPELINE ===")

gi = repo_dir / ".gitignore"
if not gi.exists():
    gi.write_text(".DS_Store\n.patch-backups/\nnode_modules/\n*.zip\n", encoding="utf-8")
    print("[OK] created .gitignore")
run_git(["init"])
print("[OK] git init")

remotes = run_git(["remote"], allow_fail=True).stdout
if "origin" not in remotes.split():
    run_git(["remote", "add", "origin", "https://github.com/cygnusorbit/keylion.git"])
    print("[OK] Added origin -> https://github.com/cygnusorbit/keylion.git")

run_git(["branch", "-M", "main"])

run_git(["add", "-A"])
print("[OK] git add -A")

staged_lines = [
    l for l in run_git(["diff", "--cached", "--name-status"], allow_fail=True).stdout.splitlines()
    if l.strip()
]
kind_count = {"M": 0, "A": 0, "D": 0, "R": 0}
for _l in staged_lines:
    _k = _l[0]
    if _k in kind_count:
        kind_count[_k] += 1
total_changed = len(staged_lines)
print(
    f"[FILES] {total_changed} changed "
    f"(modified {kind_count['M']}, added {kind_count['A']}, "
    f"deleted {kind_count['D']}, renamed {kind_count['R']})"
)
for _l in staged_lines:
    print("   " + _l.replace("\t", "  "))

commit_res = run_git(["commit", "-m", commit_msg], allow_fail=True)
if commit_res.returncode == 0:
    print(f"[OK] git commit -m '{commit_msg}'")
elif "nothing to commit" in commit_res.stdout or "nothing to commit" in commit_res.stderr:
    print(f"[INFO] Working tree clean; commit '{commit_msg}' skipped.")

run_git(["tag", "-a", "-f", tag_name, "-m", "Backup"])
print(f"[OK] git tag -a {tag_name} -m 'Backup'")

run_git(["branch", "-f", branch_backup])
print(f"[OK] git branch {branch_backup}")

print("[PUSHING] git push -u origin main --force-with-lease ...")
push_res = run_git(["push", "-u", "origin", "main", "--force-with-lease"])
if push_res.returncode == 0:
    print("[SUCCESS] Pushed cleanly to origin/main.")
else:
    print(f"[PUSH OUTPUT]\n{push_res.stdout.strip()}\n{push_res.stderr.strip()}")

print(
    f"[SUMMARY] version-synced files: {len(UPDATED)} ({', '.join(UPDATED) or 'none'}) | "
    f"files changed in commit: {total_changed}"
)
print(f"\n[COMPLETE] Version {target_version} updated, committed as '{commit_msg}', and pushed.")
