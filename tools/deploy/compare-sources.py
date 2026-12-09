"""Read-only source comparison; never copies or approves release changes."""

import argparse
import hashlib
import json
import os
from datetime import datetime, timedelta, timezone
from pathlib import Path


SOURCE_DIRECTORIES = ("app", "bootstrap", "config", "database", "public", "resources", "routes", "scripts")
ROOT_FILES = ("artisan", "composer.json", "composer.lock", "package.json", "package-lock.json", "postcss.config.js", "tailwind.config.js", "vite.config.js", ".env.example")
EXCLUDED_DIRECTORIES = {"bootstrap/cache", "public/storage", "public/hot"}


MOBILE_FILES = ("App.js", "index.js", "app.json", "app.config.js", "eas.json", "babel.config.js", "metro.config.js", "package.json", "package-lock.json", ".env.example", ".gitignore", "AGENTS.md", "README.md")


def inventory(root, component="backend"):
    files = {}
    candidates = [root / name for name in (MOBILE_FILES if component == "mobile" else ROOT_FILES)]
    if component == "backend":
        candidates.append(root / "tools/loadtest/location-ping.php")
    for name in (("src", "assets", "tests") if component == "mobile" else SOURCE_DIRECTORIES):
        base = root / name
        if not base.is_dir() or base.is_symlink():
            continue
        for directory, children, names in os.walk(base, followlinks=False):
            here = Path(directory)
            children[:] = sorted(child for child in children if not (here / child).is_symlink()
                and (here / child).relative_to(root).as_posix() not in EXCLUDED_DIRECTORIES)
            candidates.extend(here / name for name in names)
    for path in candidates:
        name = path.name.lower()
        private = (name.startswith(".env") and path.relative_to(root).as_posix() != ".env.example") \
            or name in ("auth.json", "credentials.json") \
            or path.suffix.lower() in (".key", ".pem", ".jks", ".keystore", ".p12", ".sqlite", ".bak", ".log")
        if private or not path.is_file() or path.is_symlink():
            continue
        files[path.relative_to(root).as_posix()] = path
    return files


def category(path, component="backend"):
    if component == "mobile" and path in ("app.json", "app.config.js", "eas.json", ".env.example", "src/api/environment.js"):
        return "Konfigurasi lingkungan"
    if component == "mobile" and path.startswith("tests/"):
        return "Pengujian"
    if path.startswith("tools/loadtest/"):
        return "Alat staging"
    if path == ".env.example":
        return "Template konfigurasi"
    if path.startswith("database/migrations/"):
        return "Migration"
    if path.startswith("public/build/"):
        return "Assets hasil build"
    return "Source aplikasi"


def compare(production, staging, component="backend"):
    production, staging = Path(production).resolve(), Path(staging).resolve()
    if not production.is_dir() or not staging.is_dir():
        raise ValueError("Folder production dan staging harus tersedia.")
    if production == staging:
        raise ValueError("Folder production dan staging harus berbeda.")
    left, right = inventory(production, component), inventory(staging, component)
    result = {"component": component, "production": str(production), "staging": str(staging), "production_count": len(left),
        "staging_count": len(right), "equal_count": 0, "line_ending_only": [], "changes": []}
    for path in sorted(set(left) | set(right)):
        before = left[path].read_bytes() if path in left else None
        after = right[path].read_bytes() if path in right else None
        if before == after:
            result["equal_count"] += 1
            continue
        if before is not None and after is not None and b"\x00" not in before + after \
                and before.replace(b"\r\n", b"\n") == after.replace(b"\r\n", b"\n"):
            result["line_ending_only"].append(path)
            continue
        result["changes"].append({"path": path, "status": "A" if before is None else "D" if after is None else "M",
            "category": category(path, component), "production_sha256": hashlib.sha256(before).hexdigest() if before is not None else None,
            "staging_sha256": hashlib.sha256(after).hexdigest() if after is not None else None})
    return result


def render(result):
    generated = datetime.now(timezone(timedelta(hours=7))).strftime("%Y-%m-%d %H:%M WIB")
    lines = [f"# Perbandingan source {result['component']} staging dan production", "", f"Dibuat: {generated}.", "",
        f"- Production source: `{result['production']}`.", f"- Staging source: `{result['staging']}`.",
        f"- Source yang dibandingkan: production {result['production_count']} file, staging {result['staging_count']} file.",
        f"- Sama persis: {result['equal_count']}; hanya CRLF/LF: {len(result['line_ending_only'])}; berbeda: {len(result['changes'])}.", "",
        "Laporan teknis ini belum menyatakan persetujuan rilis atau membuktikan bahwa server production memakai source yang sama. Persetujuan, UAT, dan promosi dicatat terpisah pada `staging-to-production.md`.", "",
        "A = ada di staging tetapi belum ada di production; M = isi berbeda; D = ada di production tetapi tidak ada di staging. Status D harus diperiksa sebelum mempertimbangkan penghapusan apa pun.", "",
        "`.env`, kredensial, storage pengguna, dependency terpasang, cache, dan metadata ZIP tidak dibandingkan. Tests backend tidak termasuk paket deploy; tests mobile dibandingkan. `.env.example` adalah template. Alat load test ditandai sebagai alat staging, bukan otomatis calon rilis production.", "",
        "## Daftar perbedaan", "", "| Status | File | Kategori | SHA-256 production | SHA-256 staging |",
        "| --- | --- | --- | --- | --- |"]
    for row in result["changes"]:
        lines.append(f"| {row['status']} | `{row['path']}` | {row['category']} | `{row['production_sha256'] or '-'}` | `{row['staging_sha256'] or '-'}` |")
    if not result["changes"]:
        lines.extend(["", "Tidak ada perbedaan pada source deployable yang dibandingkan."])
    if result["line_ending_only"]:
        lines.extend(["", "## Hanya line ending", ""] + [f"- `{path}`." for path in result["line_ending_only"]])
    return "\n".join(lines) + "\n"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--production", required=True)
    parser.add_argument("--staging", required=True)
    parser.add_argument("--component", choices=("backend", "mobile"), default="backend")
    parser.add_argument("--output", required=True, help="Markdown otomatis; jangan gunakan file catatan persetujuan.")
    parser.add_argument("--json-output")
    args = parser.parse_args()
    result = compare(args.production, args.staging, args.component)
    output = Path(args.output)
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(render(result), encoding="utf-8")
    if args.json_output:
        Path(args.json_output).write_text(json.dumps(result, indent=2), encoding="utf-8")
    print(json.dumps({"output": str(output.resolve()), "equal": result["equal_count"],
        "line_ending_only": len(result["line_ending_only"]), "changed": len(result["changes"])}))


if __name__ == "__main__":
    main()
