#!/usr/bin/env bash
# Packt dist/event-angebot.zip. Aufruf: ./build.sh besitzer/repository
set -euo pipefail
cd "$(dirname "$0")"
main=event-angebot/event-angebot.php
header=$(sed -n 's/^ \* Version: *//p' "$main")
constant=$(sed -n "s/^const VERSION = '\(.*\)';/\1/p" "$main")
if [ -z "$header" ] || [ "$header" != "$constant" ]; then
	echo "Versionsnummern in $main passen nicht zusammen: '$header' und '$constant'" >&2
	exit 1
fi
rm -rf dist
mkdir dist
cp -R event-angebot dist/
if [ -n "${1:-}" ]; then
	sed -i "s#github.com/OWNER/REPO#github.com/$1#" "dist/$main"
fi
(cd dist && zip -qr event-angebot.zip event-angebot && rm -rf event-angebot)
echo "dist/event-angebot.zip, Version $header"
