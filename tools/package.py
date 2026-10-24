"""Build the installable plugin without host files, tests or dependencies."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import re

root = Path(__file__).resolve().parent.parent
version = re.search(r"Version:\s*([0-9.]+)", (root / "superworld-core.php").read_text()).group(1)
destination = root / "artifacts" / f"superworld-core-{version}.zip"
destination.parent.mkdir(exist_ok=True)
excluded = {"node_modules", "tests", "artifacts", ".git", "tools", "examples"}
with ZipFile(destination, "w", ZIP_DEFLATED) as archive:
    for file in sorted(root.rglob("*")):
        relative = file.relative_to(root)
        if file.is_file() and not excluded.intersection(relative.parts):
            archive.write(file, Path("superworld-core") / relative)
print(destination)
