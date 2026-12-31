"""Builds dist/400w-toolkit.zip and dist/update.json. Stops if the version numbers don't agree."""
import json, pathlib, re, shutil, sys, zipfile

root = pathlib.Path(__file__).resolve().parent.parent
plugin, dist = root / "400w-toolkit", root / "dist"
main, readme = (plugin / "400w-toolkit.php").read_text(), (plugin / "readme.txt").read_text()


def find(pattern, text):
    match = re.search(pattern, text, re.M)
    if not match:
        sys.exit(f"Not found: {pattern}")
    return match.group(1).strip()


version = find(r"^ \* Version:\s*(\S+)", main)
others = {find(r"FWTK_VERSION = '([^']+)'", main), find(r"^Stable tag:\s*(\S+)", readme)}
if others != {version} or not re.fullmatch(r"\d+\.\d+\.\d+", version):
    sys.exit(f"Version numbers don't match: {version}, {others}")
changes = find(rf"^= {re.escape(version)} =\n((?:.+\n?)+)", readme)

shutil.rmtree(dist, ignore_errors=True)
dist.mkdir()
with zipfile.ZipFile(dist / "400w-toolkit.zip", "w", zipfile.ZIP_DEFLATED) as archive:
    for path in sorted(plugin.rglob("*")):
        if path.is_file():
            archive.write(path, path.relative_to(root))
details = {
    "version": version,
    "requires": find(r"^ \* Requires at least:\s*(\S+)", main),
    "requires_php": find(r"^ \* Requires PHP:\s*(\S+)", main),
    "tested": find(r"^Tested up to:\s*(\S+)", readme),
    "changelog": changes,
}
(dist / "update.json").write_text(json.dumps(details, indent="\t") + "\n")
(dist / "notes.md").write_text(changes + "\n")
print(version)
