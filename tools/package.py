from pathlib import Path
from datetime import datetime
from hashlib import sha256
from stat import S_IFREG
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo
import json
import os

ROOT = Path(__file__).resolve().parent.parent
OUTPUT = ROOT / "ModuleQRProvisioning.zip"
TEMP = OUTPUT.with_suffix(".zip.tmp")

# Core appends a version derived from module metadata. Hash names also change
# when a replacement ZIP deliberately keeps the same module version.
ASSETS = {
    "css/provisioning.css": "App/Views/ModuleQRProvisioning/index.volt",
    "js/provisioning.js": "App/Views/ModuleQRProvisioning/index.volt",
    "js/employee-link.js": "Lib/QRProvisioningConf.php",
}

REQUIRED = {
    "module.json", "Setup/PbxExtensionSetup.php", "Lib/QRProvisioningConf.php",
    "App/Controllers/ModuleQRProvisioningController.php", "App/Views/ModuleQRProvisioning/index.volt",
    "public/assets/js/employee-link.js", "public/assets/js/provisioning.js", "vendor/autoload.php",
}


def runtime_files():
    for name in ("module.json", "composer.json", "composer.lock", "LICENSE", "README.md", "README.tr.md"):
        yield ROOT / name

    for directory in ("App", "Lib", "Messages", "Models", "Setup", "docs", "public/assets"):
        for path in (ROOT / directory).rglob("*"):
            if path.is_file() and not any(part.startswith(".") for part in path.relative_to(ROOT).parts):
                yield path

    yield ROOT / "vendor/autoload.php"
    yield from (ROOT / "vendor/composer").glob("*")
    for package in ("php-qrcode", "php-settings-container"):
        directory = ROOT / "vendor/chillerlan" / package
        yield from directory.glob("LICENSE*")
        yield from directory.glob("NOTICE*")
        yield from (directory / "src").rglob("*.php")


def main():
    files = {path.relative_to(ROOT).as_posix(): path for path in runtime_files()}
    if not REQUIRED <= files.keys() or not all(p.is_file() and not p.is_symlink() for p in files.values()):
        raise SystemExit("Install Composer dependencies and build the JavaScript before packaging.")

    entries = {name: path.read_bytes() for name, path in files.items()}
    # The UI has its own immutable copies, independent of Core's message loader.
    for locale in ("en", "tr", "ru"):
        entries[f"App/UiCatalogs/{locale}.php"] = entries[f"Messages/{locale}.php"]

    for asset, registration in ASSETS.items():
        folder, filename = asset.split("/")
        original = Path(filename)
        # Keep the original path usable while Core serves previously loaded PHP
        # that still registers it, especially the employee edit hook.
        data = entries["public/assets/" + asset]
        stamped = f"{original.stem}.{sha256(data).hexdigest()[:16]}{original.suffix}"
        prefix = f"{folder}/cache/ModuleQRProvisioning/"
        old_url, new_url = (prefix + filename).encode(), (prefix + stamped).encode()
        if entries[registration].count(old_url) != 1:
            raise SystemExit(f"Expected one registration for {asset} in {registration}.")
        entries[registration] = entries[registration].replace(old_url, new_url)
        entries[f"public/assets/{folder}/{stamped}"] = data

    # MikoPBX/PHP and Volt use the extracted files' modification times to
    # invalidate cached code, including when reinstalling the same version.
    build_time = datetime.now()
    zip_timestamp = build_time.timetuple()[:6]
    try:
        with ZipFile(TEMP, "w", compression=ZIP_DEFLATED, compresslevel=9) as archive:
            archive.comment = build_time.isoformat(timespec="seconds").encode("ascii")
            for name, data in sorted(entries.items()):
                entry = ZipInfo(name, zip_timestamp)
                entry.create_system = 3
                entry.external_attr = (S_IFREG | 0o644) << 16
                archive.writestr(entry, data, ZIP_DEFLATED, compresslevel=9)

        with ZipFile(TEMP) as archive:
            metadata = json.loads(archive.read("module.json"))
            if archive.testzip() or metadata["moduleUniqueID"] != OUTPUT.stem:
                raise SystemExit("Archive integrity or module identifier mismatch.")
            print(f"{OUTPUT.name}: {len(archive.namelist())} entries, MikoPBX >= {metadata['min_pbx_version']}")
        os.replace(TEMP, OUTPUT)
    finally:
        TEMP.unlink(missing_ok=True)


if __name__ == "__main__":
    main()

