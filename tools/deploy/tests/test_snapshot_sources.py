import importlib.util
import subprocess
import tempfile
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location("snapshots", Path(__file__).resolve().parents[1] / "snapshot-sources.py")
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class SourceSnapshotTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.repo = self.root / "repo"
        self.repo.mkdir()
        subprocess.run(["git", "init", "--quiet"], cwd=self.repo, check=True)
        self.folders = []
        for name in ("production-backend", "staging-backend", "production-mobile", "staging-mobile"):
            folder = self.root / name
            folder.mkdir()
            if "backend" in name:
                (folder / "app").mkdir()
                (folder / "app/Value.php").write_text("<?php return 1;\n")
            else:
                (folder / "App.js").write_text("export default 1;\n")
            (folder / ".env").write_text("PRIVATE_DO_NOT_COMMIT=secret\n")
            self.folders.append(folder)

    def git(self, *args):
        return subprocess.check_output(["git", *args], cwd=self.repo).decode().strip()

    def test_snapshots_leave_the_users_head_and_staged_work_untouched(self):
        (self.repo / "unrelated.txt").write_text("unfinished user work")
        subprocess.run(["git", "add", "unrelated.txt"], cwd=self.repo, check=True)
        before_head = self.git("symbolic-ref", "HEAD")
        before_index = (self.repo / ".git/index").read_bytes()
        result = module.record_snapshots(self.repo, *self.folders)
        self.assertEqual(before_head, self.git("symbolic-ref", "HEAD"))
        self.assertEqual(before_index, (self.repo / ".git/index").read_bytes())
        paths = self.git("ls-tree", "-r", "--name-only", result["staging"]["commit"])
        self.assertNotIn(".env", paths)
        self.assertIn("gps-tracker/app/Value.php", paths)

    def test_refresh_is_idempotent_and_git_diff_sees_only_the_changed_source(self):
        first = module.record_snapshots(self.repo, *self.folders)
        again = module.record_snapshots(self.repo, *self.folders)
        self.assertFalse(again["production"]["changed"])
        self.assertFalse(again["staging"]["changed"])
        self.assertEqual(first["staging"]["commit"], again["staging"]["commit"])
        (self.folders[1] / "app/Value.php").write_text("<?php return 2;\n")
        updated = module.record_snapshots(self.repo, *self.folders)
        self.assertEqual(self.git("diff", "--name-only", updated["production"]["commit"], updated["staging"]["commit"]), "gps-tracker/app/Value.php")

    def test_curated_approval_record_has_history_without_creating_an_environment_diff(self):
        ledger = self.repo / "docs/release/staging-to-production.md"
        ledger.parent.mkdir(parents=True)
        ledger.write_text("Approved source change A; deployment pending.\n")
        first = module.record_snapshots(self.repo, *self.folders)
        self.assertEqual(self.git("show", first["staging"]["commit"] + ":docs/release/staging-to-production.md"), ledger.read_text().strip())
        ledger.write_text("Approved source changes A and B; deployment pending.\n")
        second = module.record_snapshots(self.repo, *self.folders)
        self.assertNotEqual(first["staging"]["commit"], second["staging"]["commit"])
        self.assertEqual(self.git("diff", "--name-only", second["production"]["commit"], second["staging"]["commit"]), "")


if __name__ == "__main__":
    unittest.main()
