import importlib.util
import tempfile
import unittest
from pathlib import Path


SCRIPT = Path(__file__).resolve().parents[1] / "compare-sources.py"
spec = importlib.util.spec_from_file_location("compare_backend", SCRIPT)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class BackendComparisonTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.production = Path(self.temp.name) / "production"
        self.staging = Path(self.temp.name) / "staging"
        self.production.mkdir()
        self.staging.mkdir()

    def write(self, root, name, content):
        path = root / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(content)

    def test_added_changed_removed_and_equal_files_have_the_right_direction(self):
        self.write(self.production, "app/Old.php", b"old")
        self.write(self.production, "app/Changed.php", b"production")
        self.write(self.staging, "app/Changed.php", b"staging")
        self.write(self.staging, "database/migrations/new.php", b"new")
        for root in (self.production, self.staging):
            self.write(root, "routes/api.php", b"same")
        result = module.compare(self.production, self.staging)
        self.assertEqual({r["path"]: r["status"] for r in result["changes"]}, {
            "app/Old.php": "D", "app/Changed.php": "M", "database/migrations/new.php": "A",
        })
        self.assertEqual(result["equal_count"], 1)

    def test_windows_line_endings_are_reported_separately_from_source_changes(self):
        self.write(self.production, "app/OnlyLineEndings.php", b"<?php\r\nreturn 1;\r\n")
        self.write(self.staging, "app/OnlyLineEndings.php", b"<?php\nreturn 1;\n")
        result = module.compare(self.production, self.staging)
        self.assertEqual(result["changes"], [])
        self.assertEqual(result["line_ending_only"], ["app/OnlyLineEndings.php"])

    def test_server_secrets_runtime_and_package_metadata_do_not_become_release_diffs(self):
        for name in (".env", ".env.production", "auth.json", "storage/logs/laravel.log", "bootstrap/cache/config.php", "public/storage/photo.jpg", "vendor/autoload.php", "deployment-manifest.json", "STAGING-DEPLOY.md", "docs/guide.md"):
            self.write(self.staging, name, b"sensitive-placeholder-do-not-include")
        self.write(self.staging, "app/Allowed.php", b"<?php return 1;")
        result = module.compare(self.production, self.staging)
        self.assertEqual([r["path"] for r in result["changes"]], ["app/Allowed.php"])
        report = module.render(result)
        self.assertNotIn("sensitive-placeholder", report)
        self.assertNotIn("storage/logs", report)

    def test_config_templates_and_php_load_tester_are_explicitly_classified(self):
        self.write(self.staging, ".env.example", b"APP_KEY=\n")
        self.write(self.staging, "tools/loadtest/location-ping.php", b"<?php")
        result = module.compare(self.production, self.staging)
        groups = {row["path"]: row["category"] for row in result["changes"]}
        self.assertEqual(groups[".env.example"], "Template konfigurasi")
        self.assertEqual(groups["tools/loadtest/location-ping.php"], "Alat staging")

    def test_report_does_not_treat_a_missing_production_file_as_an_approved_addition(self):
        self.write(self.staging, "app/New.php", b"<?php return 1;")
        report = module.render(module.compare(self.production, self.staging))
        self.assertIn("A = ada di staging", report)
        self.assertIn("belum menyatakan persetujuan", report)
        self.assertIn("app/New.php", report)

    def test_mobile_configuration_and_new_components_are_compared_without_private_env(self):
        self.write(self.production, "app.json", b'{"name":"Production"}')
        self.write(self.staging, "app.json", b'{"name":"Staging"}')
        self.write(self.staging, "src/New.js", b"export const value=1;")
        self.write(self.staging, ".env", b"SECRET=private")
        self.write(self.staging, "node_modules/library/index.js", b"dependency")
        result = module.compare(self.production, self.staging, "mobile")
        self.assertEqual({row["path"] for row in result["changes"]}, {"app.json", "src/New.js"})
        self.assertEqual(result["changes"][0]["category"], "Konfigurasi lingkungan")


if __name__ == "__main__":
    unittest.main()
