#!/bin/bash

# Stop packaging if any script cannot be minimized.
set -euo pipefail

# Strip whitespace and comments only. Terser leaves names and code untouched without -c or -m.
minifier="$(dirname "$0")/../node_modules/.bin/terser"

find "$1" -type f -name '*.js' ! -name '*.min.js' -print0 | while IFS= read -r -d '' script; do
	"$minifier" "$script" -o "${script%.js}.min.js"
done
