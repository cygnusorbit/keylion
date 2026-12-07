#!/usr/bin/env bash
# Build a clean release zip of the free core: bin/build-zip.sh
set -euo pipefail
cd "$(dirname "$0")/.."
slug="keylion"
version="$(grep -m1 -E '^ \* Version:' keylion.php | sed -E 's/.*Version:[[:space:]]*//')"
zipdir="${KEYLION_ZIP_DIR:-$HOME/Desktop/keylion-plugin}"
mkdir -p "$zipdir"
out="${zipdir}/${slug}-${version}.zip"
rm -rf "/tmp/${slug}-build" && mkdir -p "/tmp/${slug}-build/${slug}"
rsync -a --exclude-from=.distignore ./ "/tmp/${slug}-build/${slug}/"
( cd "/tmp/${slug}-build" && zip -rq "${out}" "${slug}" )
echo "Built ${out}"
