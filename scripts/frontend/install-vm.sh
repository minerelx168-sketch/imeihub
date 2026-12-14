#!/bin/bash
# Run once from a reviewed checkout OUTSIDE the site. Never run from Actions.
set -euo pipefail
umask 077
cd "$(dirname "$0")"
[[ $EUID == 0 && $# == 3 ]] || { echo 'Usage: sudo bash install-vm.sh CONTAINER WEBROOT ACTIONS_KEY.pub'; exit 2; }
state=/var/lib/imeihub-frontend
bin=/opt/imeihub-frontend
user=gha-frontend
sudoers=/etc/sudoers.d/imeihub-frontend
[[ ! -e $bin && ! -e $sudoers && ! -e $state/git && ! -e $state/webroot ]]
if id "$user" >/dev/null 2>&1; then echo 'Refusing to reuse an account'; exit 1; fi
for tool in docker git curl php node visudo ssh-keygen; do command -v "$tool" >/dev/null; done
/usr/bin/python3 -I -c 'import sys,lxml; assert sys.version_info >= (3,10)'
[[ "$1" =~ ^[a-zA-Z0-9][a-zA-Z0-9_.-]*$ && "$2" == /* && "$2" != / && "$3" == /* ]]
[[ -f $state/reader && -f $state/known_hosts && -f "$3" ]]
pub=$(awk 'NR==1 {print $1,$2}' "$3")
[[ "$pub" =~ ^ssh-ed25519\ [A-Za-z0-9+/=]+$ ]]
ssh-keygen -l -f "$3"
[[ "$pub" != "$(ssh-keygen -y -f "$state/reader" | cut -d' ' -f1,2)" ]]
python3 -I - "$2" <<'PY'
from pathlib import Path
import runpy, sys
r = runpy.run_path('receiver.py')
site = Path(sys.argv[1])
assert site.resolve(strict=True) == site
assert not any(p.is_relative_to(site) for p in (Path.cwd(),r['BIN'],r['STATE']))
r['trusted'](site)
r['snapshot'](site)
PY
printf '%s\n' "$1" > "$state/container"
printf '%s\n' "$2" > "$state/webroot"
trap 'rm -f "$state/container" "$state/webroot"' EXIT
bash site-docker preflight
trap - EXIT
git init -q --bare "$state/git"
git --git-dir="$state/git" remote add origin git@github.com:minerelx168-sketch/imeihub.git
git --git-dir="$state/git" config core.sshCommand \
    "ssh -F /dev/null -i $state/reader -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile=$state/known_hosts"
git --git-dir="$state/git" fetch --no-tags origin refs/heads/production
install -d -m 755 "$bin"
install -m 755 forced-command receive "$bin/"
install -m 755 site-docker "$bin/site"
install -m 644 receiver.py verify.py pages.json "$bin/"
useradd --system --no-create-home --home-dir "$bin" --shell /bin/sh "$user"
install -d -m 755 "$bin/.ssh"
printf '%s ALL=(root) NOPASSWD: %s/receive ""\n' "$user" "$bin" > "$state/sudoers"
visudo -cf "$state/sudoers"
install -m 440 "$state/sudoers" "$sudoers"
printf 'restrict,command="%s/forced-command" %s\n' "$bin" "$pub" > "$bin/.ssh/authorized_keys"
chmod 644 "$bin/.ssh/authorized_keys"
echo 'Installed. No app files changed. Host public key for GitHub environment:'
cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub
