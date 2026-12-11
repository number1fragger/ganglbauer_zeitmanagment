"""Frontend auf planung.ganglbauer.com hochladen (FTP mit TLS).

Aufruf: python3 -I .claude/deploy-kas/upload_frontend.py <build-ordner>
Der FTP-Server verlangt, dass die Datenverbindung die TLS-Sitzung der
Steuerverbindung wiederverwendet – das kann curl auf dem Mac nicht (Fehler 426).
Ablauf: Live-Ordner finden, index.html/.htaccess/favicon sichern, zuerst
assets/ hochladen, zuletzt index.html. Alte assets bleiben liegen.
Das Passwort wird abgefragt und nirgends gespeichert.
"""
import ftplib
import getpass
import io
import ssl
import sys
import urllib.request
from datetime import datetime
from pathlib import Path

HOST = 'w0211295.kasserver.com'  # Ziel von planung.ganglbauer.com; Zertifikat *.kasserver.com
USER = 'w0225cb3'
SRC = Path(sys.argv[1])
BACKUP = Path(__file__).resolve().parents[2] / 'backups' / f'planung-{datetime.now():%Y-%m-%d-%H%M}'


class SessionReuseFTP(ftplib.FTP_TLS):
    def ntransfercmd(self, cmd, rest=None):
        conn, size = ftplib.FTP.ntransfercmd(self, cmd, rest)
        if self._prot_p:
            conn = self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session)
        return conn, size


def fetch(ftp: ftplib.FTP_TLS, path: str) -> bytes | None:
    buf = io.BytesIO()
    try:
        ftp.retrbinary(f'RETR {path}', buf.write)
    except ftplib.error_perm:
        return None
    return buf.getvalue()


def upload(ftp: ftplib.FTP_TLS, local: Path, remote: str) -> None:
    with local.open('rb') as fh:
        ftp.storbinary(f'STOR {remote}', fh)
    size = ftp.size(remote)
    if size != local.stat().st_size:
        sys.exit(f'Abbruch: {remote} hat am Server {size} statt {local.stat().st_size} Bytes.')


def main() -> None:
    if not (SRC / 'index.html').is_file():
        sys.exit(f'Kein Build in {SRC}.')
    password = getpass.getpass(f'FTP-Passwort für {USER}: ')
    ftp = SessionReuseFTP(HOST, context=ssl.create_default_context(), timeout=60)
    ftp.login(USER, password)
    del password
    ftp.prot_p()
    print('Verbunden.')

    live = urllib.request.urlopen('https://planung.ganglbauer.com/', timeout=20).read()
    folder = next((d for d in ('planung.ganglbauer.com', 'dist') if fetch(ftp, f'{d}/index.html') == live), None)
    if folder is None:
        sys.exit('Abbruch: kein Ordner passt zur Live-Seite. Es wurde nichts geändert.')
    ftp.cwd(folder)
    print(f'Live-Ordner: {folder}/')

    BACKUP.mkdir(parents=True, exist_ok=True)
    for name in ('index.html', '.htaccess', 'favicon.ico'):
        data = fetch(ftp, name)
        if data is not None:
            (BACKUP / name).write_bytes(data)
    print(f'Sicherung: {BACKUP}')

    if 'assets' not in ftp.nlst():
        ftp.mkd('assets')
    assets = sorted((SRC / 'assets').iterdir())
    for i, f in enumerate(assets, 1):
        upload(ftp, f, f'assets/{f.name}')
        print(f'\r  assets {i}/{len(assets)}', end='', flush=True)
    print()

    upload(ftp, SRC / 'favicon.ico', 'favicon.ico')
    upload(ftp, SRC / '.htaccess', '.htaccess')
    upload(ftp, SRC / 'index.html', 'index.html')  # erst jetzt sehen Besucher die neue Version
    ftp.quit()
    print('Fertig: index.html umgestellt. Claude kann jetzt prüfen.')


if __name__ == '__main__':
    main()
