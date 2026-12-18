#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
git diff --quiet HEAD -- || { echo 'Commit tracked changes before packaging.'; exit 1; }
dest="$PWD/storage/app/private/DueRecoverAI-$(git rev-parse --short HEAD).zip"
mkdir -p storage/app/private
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
git archive --format=tar HEAD | tar -xf - -C "$work"
cd "$work"
npm ci --ignore-scripts
npm run build

# Package the clean checkout plus production assets, never the working .env or local data.
find . -path ./node_modules -prune -o -type f ! -name paths.txt.tmp -print > "$work/paths.txt.tmp"
zip -q "$work/release.zip" -@ < "$work/paths.txt.tmp"

mv "$work/release.zip" "$dest"
echo "$dest"
shasum -a 256 "$dest"
