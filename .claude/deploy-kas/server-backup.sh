#!/bin/bash
# Sicherung am Server vor dem Update: Datenbank + API-Ordner (ohne vendor/var).
# Aufruf: .claude/deploy-kas/r 'bash -s' < .claude/deploy-kas/server-backup.sh
# Zugangsdaten liest Symfony aus der .env; sie liegen nur kurz in einer 600-Datei.
set -euo pipefail
BASE=/www/htdocs/w0225cb6
API=$BASE/api.ganglbauer.com
STAMP=$(date +%Y-%m-%d-%H%M)
OUT=$BASE/backups
mkdir -p "$OUT" && chmod 700 "$OUT"

CNF=$(mktemp) && chmod 600 "$CNF"
trap 'rm -f "$CNF"' EXIT
DB=$(cd "$API" && php84 -r '
  require "vendor/autoload.php";
  (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env");
  // wie %env(resolve:DATABASE_URL)%: "%%" steht fuer ein "%"
  $u = parse_url(str_replace("%%", "%", $_SERVER["DATABASE_URL"]));
  $q = fn ($v) => "\"" . addcslashes($v, "\\\"") . "\"";
  file_put_contents($argv[1], sprintf("[client]\nuser=%s\npassword=%s\nhost=%s\nport=%d\n",
    $q(rawurldecode($u["user"])), $q(rawurldecode($u["pass"] ?? "")), $q($u["host"]), $u["port"] ?? 3306));
  echo ltrim($u["path"], "/");
' "$CNF")

mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$DB" | gzip > "$OUT/db-$STAMP.sql.gz"
tar czf "$OUT/api-$STAMP.tgz" -C "$BASE" --exclude=api.ganglbauer.com/vendor --exclude=api.ganglbauer.com/var api.ganglbauer.com
chmod 600 "$OUT"/*
echo "STAMP=$STAMP"
echo "Tabellen im Dump: $(gunzip -c "$OUT/db-$STAMP.sql.gz" | grep -c '^CREATE TABLE')"
