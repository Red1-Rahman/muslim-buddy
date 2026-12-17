#!/usr/bin/env python3
"""Validate Muslim Buddy Quran and hadith data files.

Read-only. Never modifies data. Never touches a database.

    python .agents/skills/quran-hadith-data/scripts/validate_content.py
    python .agents/skills/quran-hadith-data/scripts/validate_content.py --strict --json

Sources checked:
  resources/views/quran/*.json              one file per surah
  scripts/quran-text-baseline.json          committed verse-text fingerprints
  resources/views/hadiths/<Collection>/Chapter*.csv
  database/seeders/SurahSeeder.php          reference ayah counts (the repo's own list)

Requires: pydantic>=2 (pip install pydantic)
Exit code: 1 if any error was found (warnings do not fail unless --strict).
"""
from __future__ import annotations

import argparse
import csv
import hashlib
import json
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path

from pydantic import BaseModel, ConfigDict, Field, ValidationError, field_validator

try:
    csv.field_size_limit(sys.maxsize)
except OverflowError:
    csv.field_size_limit(2**31 - 1)

EXPECTED_COLLECTIONS = {"Bukhari", "Muslim", "AbuDaud", "Tirmizi", "Nesai", "IbnMaja"}
HADITH_COLUMNS = [
    "Chapter_Number", "Chapter_English", "Chapter_Arabic",
    "Section_Number", "Section_English", "Section_Arabic",
    "Hadith_number", "English_Hadith", "English_Isnad", "English_Matn",
    "Arabic_Hadith", "Arabic_Isnad", "Arabic_Matn", "Arabic_Comment",
    "English_Grade", "Arabic_Grade",
]
ASCII_LETTERS = re.compile(r"[A-Za-z]")


# ---------------------------------------------------------------- models

class Ayah(BaseModel):
    model_config = ConfigDict(extra="ignore")

    number: int = Field(ge=1)
    # null text occurs in real files as a placeholder for ayahs not yet filled in
    arabic: str | None = None
    english: str | None = None

    @field_validator("arabic")
    @classmethod
    def arabic_not_blank(cls, v: str | None) -> str | None:
        if v is None:
            return v
        if not v.strip():
            raise ValueError("empty Arabic text")
        if "\x00" in v:
            raise ValueError("NUL byte in Arabic text")
        return v


class Surah(BaseModel):
    model_config = ConfigDict(extra="ignore")

    number: int = Field(ge=1, le=114)
    name: str | None = None
    arabic_name: str | None = None
    english_name: str | None = None
    number_of_ayah: int | None = Field(default=None, ge=1)
    ayahs: list[Ayah] = Field(default_factory=list)


class SurahFile(BaseModel):
    surah: Surah


class HadithRow(BaseModel):
    model_config = ConfigDict(extra="ignore")

    Chapter_Number: float
    Hadith_number: str
    English_Hadith: str
    Arabic_Hadith: str
    English_Grade: str = ""
    Arabic_Grade: str = ""

    @field_validator("Hadith_number")
    @classmethod
    def number_or_range(cls, v: str) -> str:
        # plain numbers ("12.0") and combined ranges ("3667-3668") both occur in the data
        if not re.fullmatch(r"\d+(\.\d+)?(\s*-\s*\d+(\.\d+)?)*", v.strip()):
            raise ValueError(f"unrecognized hadith number {v!r}")
        return v.strip()

    @field_validator("English_Hadith", "Arabic_Hadith")
    @classmethod
    def not_blank(cls, v: str) -> str:
        if not v.strip():
            raise ValueError("empty text")
        return v


# ---------------------------------------------------------------- report

class Report:
    def __init__(self) -> None:
        self.errors: list[str] = []
        self.warnings: list[str] = []
        self.info: dict[str, object] = {}

    def error(self, msg: str) -> None:
        self.errors.append(msg)

    def warn(self, msg: str) -> None:
        self.warnings.append(msg)


def seeder_ayah_counts(repo: Path, report: Report) -> dict[int, int]:
    path = repo / "database/seeders/SurahSeeder.php"
    if not path.exists():
        report.warn("SurahSeeder.php not found, skipping ayah count cross-check")
        return {}
    text = path.read_text(encoding="utf-8")
    pairs = re.findall(r"'surah_number'\s*=>\s*(\d+).*?'total_verses'\s*=>\s*(\d+)", text)
    counts = {int(n): int(t) for n, t in pairs}
    if len(counts) != 114:
        report.error(f"SurahSeeder lists {len(counts)} surahs, expected 114")
    if sum(counts.values()) != 6236:
        report.error(f"SurahSeeder total verses is {sum(counts.values())}, expected 6236")
    return counts


# ---------------------------------------------------------------- checks

def n_declared_mismatch(parsed: Surah, expected: int | None) -> bool:
    return (
        expected is not None
        and parsed.number_of_ayah is not None
        and parsed.number_of_ayah != expected
    )


def ayah_text_hash(ayah: Ayah) -> str:
    text = json.dumps(
        [ayah.arabic, ayah.english],
        ensure_ascii=False,
        separators=(",", ":"),
    ).encode("utf-8")
    return hashlib.sha256(text).hexdigest()


def check_quran(repo: Path, report: Report, strict: bool) -> None:
    counts = seeder_ayah_counts(repo, report)
    baseline_path = repo / ".agents/skills/quran-hadith-data/scripts/quran-text-baseline.json"
    try:
        baseline = json.loads(baseline_path.read_text(encoding="utf-8"))
    except (OSError, ValueError) as exc:
        report.error(f"Quran text baseline unavailable: {exc}")
        baseline = {}

    if not isinstance(baseline, dict) or any(
        not isinstance(key, str) or not isinstance(digest, str)
        or not re.fullmatch(r"\d+:\d+", key)
        or not re.fullmatch(r"[0-9a-f]{64}", digest)
        for key, digest in baseline.items()
    ):
        report.error("Quran text baseline has an invalid structure")
        baseline = {}

    files = sorted((repo / "resources/views/quran").glob("*.json"))
    seen: dict[int, str] = {}
    checked_text_keys: set[str] = set()
    stubs, partial, complete = [], [], []

    for path in files:
        try:
            raw = json.loads(path.read_text(encoding="utf-8"))
            parsed = SurahFile.model_validate(raw).surah
        except (ValueError, ValidationError) as exc:
            report.error(f"{path.name}: invalid structure: {str(exc).splitlines()[0]}")
            continue

        if parsed.number in seen:
            report.error(f"{path.name}: duplicate surah number {parsed.number} (also {seen[parsed.number]})")
        seen[parsed.number] = path.name

        n = len(parsed.ayahs)
        expected = counts.get(parsed.number)
        if n and not (parsed.name and parsed.arabic_name):
            report.error(f"{path.name}: has ayahs but missing name or arabic_name")
        if n_declared_mismatch(parsed, expected):
            report.error(f"{path.name}: number_of_ayah={parsed.number_of_ayah}, seeder says {expected}")

        if n:
            numbers = [a.number for a in parsed.ayahs]
            if numbers != list(range(1, n + 1)):
                report.error(f"{path.name}: ayah numbers are not contiguous from 1")
            for a in parsed.ayahs:
                text_key = f"{parsed.number}:{a.number}"
                checked_text_keys.add(text_key)
                expected_hash = baseline.get(text_key)
                if expected_hash is None:
                    report.error(f"{path.name}: ayah {a.number} has no text baseline")
                elif ayah_text_hash(a) != expected_hash:
                    report.error(f"{path.name}: ayah {a.number} text differs from the committed baseline")

                if a.arabic and ASCII_LETTERS.search(a.arabic):
                    report.error(f"{path.name}: ayah {a.number} Arabic text contains Latin letters")
                if a.arabic and not (a.english or "").strip():
                    report.warn(f"{path.name}: ayah {a.number} has Arabic but no English translation")
            if expected is not None and n > expected:
                report.error(f"{path.name}: {n} ayahs, more than the {expected} expected")

        filled = sum(1 for a in parsed.ayahs if a.arabic)
        if filled == 0:
            stubs.append(path.name)
        elif expected is not None and filled < expected:
            partial.append(f"{path.name} ({filled}/{expected} filled)")
        else:
            complete.append(path.name)

    missing = sorted(set(range(1, 115)) - set(seen))
    if missing:
        report.error(f"missing surah files for numbers: {missing}")
    if len(files) != 114:
        report.error(f"found {len(files)} surah JSON files, expected 114")

    missing_baseline_keys = sorted(set(baseline) - checked_text_keys)
    if missing_baseline_keys:
        report.error(f"Quran text baseline entries missing from source files: {missing_baseline_keys[:10]}")

    report.info["quran_json"] = {
        "files": len(files), "complete": len(complete),
        "partial": len(partial), "stub_empty": len(stubs),
    }
    note = (
        "The JSON files are NOT a complete Quran source: production verses come from the "
        "Quran Foundation API via VerseSeeder. Stub and partial files are expected until "
        "the maintainer decides otherwise."
    )
    report.info["quran_json_note"] = note
    if stubs or partial:
        msg = f"{len(stubs)} stub (no ayahs) and {len(partial)} partial surah JSON files: {partial[:3]}"
        (report.error if strict else report.warn)(msg)


def grade_family(grade: str) -> str:
    g = grade.strip().lower()
    if g in {"", "nan"}:
        return "(blank)"
    for key, fam in (("sahih", "sahih"), ("hasan", "hasan"), ("da", "daif"), ("maudu", "fabricated"),
                     ("munkar", "munkar"), ("shadh", "shadh")):
        if key in g:
            return fam
    return "other"


def check_hadith(repo: Path, report: Report, strict: bool) -> None:
    root = repo / "resources/views/hadiths"
    folders = {p.name for p in root.iterdir() if p.is_dir()} if root.exists() else set()
    extra = folders - EXPECTED_COLLECTIONS
    missing = EXPECTED_COLLECTIONS - folders
    if extra:
        report.error(f"unexpected hadith collection folders (only six allowed): {sorted(extra)}")
    if missing:
        report.error(f"missing hadith collection folders: {sorted(missing)}")

    per_collection: dict[str, int] = {}
    families: dict[str, Counter] = defaultdict(Counter)
    raw_grades: Counter = Counter()
    seen_keys: set[tuple[str, float, str, str]] = set()
    dup = 0
    invalid = 0
    invalid_samples: list[str] = []

    for coll in sorted(folders & EXPECTED_COLLECTIONS):
        rows = 0
        for path in sorted((root / coll).glob("Chapter*.csv")):
            with path.open(encoding="utf-8", newline="") as fh:
                reader = csv.DictReader(fh)
                if reader.fieldnames != HADITH_COLUMNS:
                    report.error(f"{coll}/{path.name}: unexpected header {reader.fieldnames}")
                    continue
                for line_no, row in enumerate(reader, start=2):
                    try:
                        parsed = HadithRow.model_validate(row)
                    except ValidationError as exc:
                        first = exc.errors()[0]
                        invalid += 1
                        if len(invalid_samples) < 5:
                            invalid_samples.append(f"{coll}/{path.name}:{line_no} {first['loc'][0]}: {first['msg']}")
                        continue
                    rows += 1
                    families[coll][grade_family(parsed.English_Grade)] += 1
                    raw_grades[parsed.English_Grade.strip()] += 1
                    key = (coll, parsed.Chapter_Number, parsed.Hadith_number, row["Section_Number"])
                    if key in seen_keys:
                        dup += 1
                    seen_keys.add(key)
        per_collection[coll] = rows

    if invalid:
        (report.error if strict else report.warn)(
            f"{invalid} hadith rows failed row checks (empty text or odd number). Samples: {invalid_samples}"
        )
    if dup:
        report.warn(f"{dup} rows repeat (collection, chapter, section, hadith number)")
    blank = sum(f["(blank)"] for f in families.values())
    other = sum(f["other"] for f in families.values())
    if blank:
        (report.error if strict else report.warn)(f"{blank} hadith rows have a blank or 'nan' English grade")
    if other:
        report.warn(f"{other} rows have a grade outside the known families")

    report.info["hadith"] = {
        "rows_per_collection": per_collection,
        "total_rows": sum(per_collection.values()),
        "invalid_rows": invalid,
        "grade_families": {c: dict(v) for c, v in families.items()},
        "distinct_raw_grade_strings": len(raw_grades),
        "note": "Grades are preserved as published. Do not normalize or upgrade grades in code.",
    }


# ---------------------------------------------------------------- main

def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--repo", default=".", help="repository root (default: current directory)")
    ap.add_argument("--strict", action="store_true", help="treat stubs, partial surahs, blank grades and invalid hadith rows as errors")
    ap.add_argument("--json", action="store_true", help="print a JSON report")
    args = ap.parse_args()

    repo = Path(args.repo).resolve()
    report = Report()
    check_quran(repo, report, args.strict)
    check_hadith(repo, report, args.strict)

    if args.json:
        print(json.dumps({"errors": report.errors, "warnings": report.warnings, "info": report.info},
                         ensure_ascii=False, indent=2))
    else:
        print("== Muslim Buddy content validation ==")
        print(json.dumps(report.info, ensure_ascii=False, indent=2))
        for w in report.warnings[:40]:
            print(f"WARN  {w}")
        if len(report.warnings) > 40:
            print(f"WARN  ... {len(report.warnings) - 40} more warnings")
        for e in report.errors[:80]:
            print(f"ERROR {e}")
        if len(report.errors) > 80:
            print(f"ERROR ... {len(report.errors) - 80} more errors")
        print(f"\n{len(report.errors)} error(s), {len(report.warnings)} warning(s)")
    return 1 if report.errors else 0


if __name__ == "__main__":
    sys.exit(main())
