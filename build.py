"""Builds the extension package in dist/ (python build.py)."""
import os
import sys
import zipfile

ROOT = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(ROOT, 'upload')
VERSION = '2.0.0'
# OpenCart 4 names the extension's folder after the file: it must be cmi.ocmod.zip.
OC4 = os.path.isfile(os.path.join(SRC, 'install.json'))
NAME = 'cmi.ocmod.zip' if OC4 else 'cmi_opencart3_v%s.ocmod.zip' % VERSION
os.makedirs(os.path.join(ROOT, 'dist'), exist_ok=True)
target = os.path.join(ROOT, 'dist', NAME)
count = 0
with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as package:
    for folder, dirs, files in os.walk(SRC):
        dirs.sort()
        for name in sorted(files):
            path = os.path.join(folder, name)
            relative = os.path.relpath(path, SRC).replace(os.sep, '/')
            # OpenCart 3's installer copies upload/...; OpenCart 4's takes the files at the root.
            package.write(path, relative if OC4 else 'upload/' + relative)
            count += 1
print('%s: %d files' % (os.path.relpath(target, ROOT), count))
sys.exit(0)
