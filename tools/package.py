"""Build the installable plugin without host files, tests or dependencies."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import re

root = Path(__file__).resolve().parent.parent
version = re.search(r"Version:\s*([0-9.]+)", (root / "superworld-core.php").read_text()).group(1)
destination = root / "artifacts" / f"superworld-core-{version}.zip"
destination.parent.mkdir(exist_ok=True)
runtime = {"assets", "acf-json", "templates", "modules", "src", "autoload.php", "superworld-core.php"}
excluded = {"node_modules", "tests", ".git", "scss", "asset-report.json", "AGENTS.md", "package.json", "package-lock.json"}
with ZipFile(destination, "w", ZIP_DEFLATED) as archive:
    for file in sorted(file for name in runtime for file in
                       ([(root / name)] if (root / name).is_file() else (root / name).rglob("*"))):
        relative = file.relative_to(root)
        if (file.is_file() and not excluded.intersection(relative.parts)
                and file.suffix.lower() not in {".map", ".scss", ".md", ".env", ".log", ".zip"}
                and not any(part.startswith(".") for part in relative.parts)):
            if relative.parts[:2] == ("assets", "js") and file.name not in {"series-layout.js", "website-editorial.js"}:
                continue
            archive.write(file, Path("superworld-core") / relative)
print(destination)
