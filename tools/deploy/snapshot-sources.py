"""Record filtered source snapshots in local Git refs without touching HEAD or the real index."""

import argparse
import importlib.util
import json
import os
import subprocess
import tempfile
from pathlib import Path

spec = importlib.util.spec_from_file_location("source_comparison", Path(__file__).with_name("compare-sources.py"))
comparison = importlib.util.module_from_spec(spec)
spec.loader.exec_module(comparison)

PRODUCTION_REF = "refs/compare/production-source"
STAGING_REF = "refs/compare/staging-source"


def git(repo, *args, data=None, env=None, missing_ok=False):
    run = subprocess.run(["git", "-c", "user.name=Source comparison", "-c", "user.email=source-comparison@local.invalid",
        "-c", "commit.gpgsign=false", *args], cwd=repo, input=data, stdout=subprocess.PIPE, stderr=subprocess.PIPE, env=env)
    if run.returncode:
        if missing_ok:
            return None
        raise RuntimeError(run.stderr.decode("utf-8", errors="replace").strip())
    return run.stdout.decode("utf-8").strip()


def collect(backend, mobile):
    result = {}
    for root, component, prefix in [(Path(backend).resolve(), "backend", "gps-tracker"), (Path(mobile).resolve(), "mobile", "gps-tracker-mobile")]:
        if not root.is_dir():
            raise ValueError(f"Folder source tidak tersedia: {root}")
        files = comparison.inventory(root, component)
        if not files:
            raise ValueError(f"Folder source kosong: {root}")
        for name, path in files.items():
            result[f"{prefix}/{name}"] = path
    return result


def record_one(repo, ref, files, fallback_parent=None):
    previous = git(repo, "rev-parse", "--verify", ref, missing_ok=True)
    scratch_parent = Path(repo) / "tmp"
    scratch_parent.mkdir(exist_ok=True)
    with tempfile.TemporaryDirectory(prefix="git-source-index-", dir=scratch_parent) as scratch:
        # Verify the automatic cleanup's absolute target stays inside this workspace.
        assert Path(scratch).resolve().is_relative_to(scratch_parent.resolve())
        env = {**os.environ, "GIT_INDEX_FILE": str(Path(scratch) / "index")}
        git(repo, "read-tree", "--empty", env=env)
        rows = []
        for name, path in sorted(files.items()):
            raw = path.read_bytes()
            if b"\x00" not in raw:
                raw = raw.replace(b"\r\n", b"\n")
            blob = git(repo, "hash-object", "-w", "--stdin", data=raw)
            rows.append(f"100644 {blob}\t{name}\0".encode("utf-8"))
        git(repo, "update-index", "-z", "--index-info", data=b"".join(rows), env=env)
        tree = git(repo, "write-tree", env=env)
        if previous and git(repo, "rev-parse", f"{previous}^{{tree}}") == tree:
            return {"ref": ref, "commit": previous, "changed": False, "files": len(files)}
        parent = previous or fallback_parent
        args = ["commit-tree", tree] + (["-p", parent] if parent else [])
        commit = git(repo, *args, data=f"Source comparison snapshot: {ref}\n\nLocal comparison only; not a deployment or release approval.\n".encode())
        git(repo, "update-ref", ref, commit, previous or "0" * len(commit))
        return {"ref": ref, "commit": commit, "changed": True, "files": len(files)}


def record_snapshots(repo, production_backend, staging_backend, production_mobile, staging_mobile):
    repo = Path(repo).resolve()
    git(repo, "rev-parse", "--git-dir")
    if Path(production_backend).resolve() == Path(staging_backend).resolve() or Path(production_mobile).resolve() == Path(staging_mobile).resolve():
        raise ValueError("Production dan staging harus memakai folder yang berbeda.")
    production_files = collect(production_backend, production_mobile)
    staging_files = collect(staging_backend, staging_mobile)
    ledger_path = repo / "docs/release/staging-to-production.md"
    if ledger_path.is_symlink():
        raise ValueError("Catatan persetujuan harus berupa file biasa, bukan symlink.")
    if ledger_path.is_file():
        production_files["docs/release/staging-to-production.md"] = ledger_path
        staging_files["docs/release/staging-to-production.md"] = ledger_path
    production = record_one(repo, PRODUCTION_REF, production_files)
    staging = record_one(repo, STAGING_REF, staging_files, production["commit"])
    return {"production": production, "staging": staging, "head_and_real_index_unchanged": True}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", default=str(Path(__file__).resolve().parents[2]))
    parser.add_argument("--production-backend", required=True)
    parser.add_argument("--staging-backend", required=True)
    parser.add_argument("--production-mobile", required=True)
    parser.add_argument("--staging-mobile", required=True)
    parser.add_argument("--record")
    args = parser.parse_args()
    result = record_snapshots(args.repo, args.production_backend, args.staging_backend, args.production_mobile, args.staging_mobile)
    if args.record:
        Path(args.record).write_text(json.dumps(result, indent=2), encoding="utf-8")
    print(json.dumps(result, indent=2))


if __name__ == "__main__":
    main()
