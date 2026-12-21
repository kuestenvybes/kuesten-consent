"""Rebuild from the pinned open-cookie-database.csv, run from project root."""
import csv
import hashlib
import json
from pathlib import Path
import sys

source = Path(sys.argv[1])
if hashlib.sha256(source.read_bytes()).hexdigest() != '851651208196dc2af44e49067d2744e0c7e63909e73d019ea68ea03a6265d8f3':
    raise ValueError('Unexpected CSV revision')
rows = []
with source.open(encoding='utf-8-sig', newline='') as stream:
    for row in csv.DictReader(stream):
        platform, category, key, domain, duration, controller, wildcard = [
            (row[field] or '').strip() for field in ('Platform', 'Category', 'Cookie / Data Key name',
                                                     'Domain', 'Retention period', 'Data Controller', 'Wildcard match')]
        if platform and key and category in ('Marketing', 'Analytics', 'Functional', 'Necessary', 'Security', 'Personalization'):
            rows.append([platform, category, key, domain.lower().lstrip('.'), duration, controller, wildcard == '1'])
Path('data/cookies.json').write_text('[\n' + ',\n'.join(json.dumps(r, ensure_ascii=False) for r in sorted(rows)) + '\n]\n', encoding='utf8')
print(len(rows), len(set(r[0] for r in rows)))
