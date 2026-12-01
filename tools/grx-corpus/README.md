# GRX export corpus (final verification §7)

Builds **every** Khotab GRX export of the local `olddb` (14,115 whole-series + 72,516 category exports, the population
of `docs/reports/grx-export-solution-design.md` §17.4) through the real HTTP kernel, **read-only** (the `main` session
is `SET SESSION TRANSACTION READ ONLY` and verified; array cache; log next to the output), twice per export, and
compares two trees byte for byte.

```sh
# the baseline: the previous release with the approved GRX files (the five runtime files at their approved SHA-256)
B1=$(mktemp -d); git archive 8fc84f8 | tar -x -C "$B1"; cp -a vendor "$B1/"; cp .env "$B1/"   # local settings only
cp app/Domain/Content/Http/Controllers/CategoryDownItemsController.php "$B1/app/Domain/Content/Http/Controllers/"
mkdir -p "$B1/app/Domain/Content/Support/Grx" && cp app/Domain/Content/Support/Grx/*.php "$B1/app/Domain/Content/Support/Grx/"
mkdir -p "$B1"/storage/{framework/{cache/data,sessions,views},logs}
OUT=$(mktemp -d)
for s in 0 1; do php tools/grx-corpus/corpus.php . "$OUT/cand-$s.jsonl" $s 2 & done; wait
for s in 0 1; do php tools/grx-corpus/corpus.php "$B1" "$OUT/base-$s.jsonl" $s 2 & done; wait
python3 tools/grx-corpus/compare.py "$OUT/base" "$OUT/cand"
rm -rf "$B1"   # it holds a copy of .env
```

Checks per export: HTTP status; body SHA-256 and length; `Content-Disposition` / `Content-Type`; Windows-1256
decodable; no control byte outside CR LF; one `URL:` record per visible material; every `File:` name present and
Windows-unique; longest path ≤ 259; built twice identical.
