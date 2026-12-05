"""Build the Windows x64 release from this checkout and an official PHP archive."""
import argparse
import hashlib
import os
from pathlib import Path
import subprocess
import tempfile
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PHP_ZIP = "php-8.4.28-nts-Win32-vs17-x64.zip"
SHA256 = "c1f9280588b7b6ad7b518969022f0b0175f106fab9d0639ad0e4ce7cd47ac1ed"
FILES = {
    "xkt": ["index.html", "admin/index.html", "app.js", "style.css", "api.php",
            "card-art.svg", "favicon.svg", "school-logo.png"],
    "xkt-data": ["db.php", "schema.sql", "upgrade-v2.sql", "upgrade-v3.sql"],
}
RUNTIME = ["php.exe", "php8.dll", "libsqlite3.dll", "ext/php_mbstring.dll",
           "ext/php_pdo_sqlite.dll", "license.txt", "readme-redist-bins.txt"]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php-zip", type=Path)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        archive = args.php_zip or directory / PHP_ZIP
        if not args.php_zip:
            url = "https://downloads.php.net/~windows/releases/"
            try:
                urllib.request.urlretrieve(url + PHP_ZIP, archive)
            except urllib.error.HTTPError as error:
                if error.code != 404:
                    raise
                urllib.request.urlretrieve(url + "archives/" + PHP_ZIP, archive)
        if hashlib.sha256(archive.read_bytes()).hexdigest() != SHA256:
            raise ValueError("PHP archive SHA-256 does not match the pinned release")
        resource = directory / "site.zip"
        with zipfile.ZipFile(resource, "w", zipfile.ZIP_DEFLATED) as site:
            for folder, names in FILES.items():
                for name in names:
                    site.write(ROOT / folder / name, folder + "/" + name)
            with zipfile.ZipFile(archive) as php:
                for name in RUNTIME:
                    site.writestr("runtime/" + name, php.read(name))
        compiler = Path(os.environ["WINDIR"]) / "Microsoft.NET/Framework64/v4.0.30319/csc.exe"
        version = (ROOT / "VERSION").read_text(encoding="utf-8-sig").strip()
        metadata = directory / "Version.cs"
        metadata.write_text(f'[assembly: System.Reflection.AssemblyVersion("{version}.0")]\n',encoding="ascii")
        subprocess.run([str(compiler), "/nologo", "/target:winexe", "/platform:x64",
                        "/reference:System.IO.Compression.dll", "/reference:System.IO.Compression.FileSystem.dll",
                        "/resource:" + str(resource) + ",site.zip", "/out:" + str(args.output.resolve()),
                        str(metadata), str(ROOT / "windows/Launcher.cs")], check=True)


if __name__ == "__main__":
    main()
