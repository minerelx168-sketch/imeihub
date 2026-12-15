#!/bin/bash
set -Eeuo pipefail
umask 077
cd /opt/imeihub
sha=e19a8c00a5b18107b41af2a65adeea7e942f76bd
url=https://raw.githubusercontent.com/minerelx168-sketch/imeihub/$sha
old=5452f5fa3b3ff406ee85f228f14c930f35cfe6226d667067ec2d3507ec51cd60
new=53294b58ac8196ff4037b4b578408a92d57554b7ca48b439a502133462ef7067
css=1a7e6dd3dd6629615ae84ce9b68191cd1a6e279a5f345c12a11e53464d3b4995
test -f check.php && test ! -L check.php && test ! -L assets && test ! -L assets/css || exit 1
test ! -L assets/css/check.css || exit 1
verify() { echo "$1  $2" | sha256sum -c -; }
if verify "$new" check.php 2>/dev/null >/dev/null; then
    verify "$css" assets/css/check.css
    echo 'Already installed'
    exit 0
fi
if ! verify "$old" check.php; then
    echo 'STOP: VM differs; no files changed'
    sha256sum check.php
    grep -nE 'check-(head|shell|balance|form|quick-actions)|layout_head\(' check.php || :
    exit 1
fi
test ! -e assets/css/check.css || verify "$css" assets/css/check.css
grep -q "function icon(" includes/icons.php
grep -q 'extraHead' includes/layout.php
test "$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}' imeihub-app-1)" = /opt/imeihub
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
curl -fsS --max-time 45 "$url/check.php" -o "$tmp/check.php"
curl -fsS --max-time 45 "$url/assets/css/check.css" -o "$tmp/check.css"
verify "$new" "$tmp/check.php"
verify "$css" "$tmp/check.css"
docker exec -i -u www-data imeihub-app-1 php -n -l < "$tmp/check.php"
backup=$(mktemp -d /var/backups/imeihub-155.XXXXXXXX)
cp -p check.php "$backup/check.php"
verify "$old" "$backup/check.php"
echo "Backup: $backup/check.php"
put() {
    local stage
    stage=$(mktemp "$(dirname "$2")/.check155.XXXXXXXX.php")
    install -m 644 "$1" "$stage"
    if [[ "$2" == check.php ]]; then
        chown --reference="$backup/check.php" "$stage"
        chmod --reference="$backup/check.php" "$stage"
    fi
    mv -fT "$stage" "$2"
}
added=0
rollback() {
    trap - ERR
    put "$backup/check.php" check.php
    if [[ "$added" == 1 ]]; then rm -f assets/css/check.css; fi
    echo 'ROLLED BACK'
    exit 1
}
verify "$old" check.php
if [[ ! -e assets/css/check.css ]]; then put "$tmp/check.css" assets/css/check.css; added=1; fi
trap rollback ERR
put "$tmp/check.php" check.php
verify "$new" check.php
verify "$css" assets/css/check.css
docker exec -u www-data imeihub-app-1 php -n -l /var/www/html/check.php
docker exec -u www-data imeihub-app-1 php -n -r 'exit(is_readable("/var/www/html/assets/css/check.css") ? 0 : 1);'
trap - ERR
echo "INSTALLED $sha"
