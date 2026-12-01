#!/usr/bin/env python3
"""Build only the WordPress.org distribution files into DEST/simple-search-rewrite."""
import pathlib
import shutil
import sys
import zipfile

root = pathlib.Path(__file__).resolve().parent.parent
dest = pathlib.Path(sys.argv[1]).resolve()
plugin = dest / 'simple-search-rewrite'
plugin.mkdir(parents=True, exist_ok=True)
files = ['Licence', 'Readme.md', 'Readme.txt', 'simple-search-rewrite.php', 'index.php']
if set(path.name for path in plugin.iterdir()) - set(files):
    raise SystemExit('Refusing to package a directory containing unexpected files')
for name in files:
    shutil.copyfile(root / name, plugin / name)
with zipfile.ZipFile(dest / 'simple-search-rewrite.zip', 'w', zipfile.ZIP_DEFLATED) as archive:
    for name in files:
        archive.write(plugin / name, 'simple-search-rewrite/' + name)
print(plugin)
