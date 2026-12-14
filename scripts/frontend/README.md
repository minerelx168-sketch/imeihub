# Website deployment · imeihub-prod

This is a **production-only push gate**, independent of Publish SEO articles. No change to main,
article credentials, checkout, API, payments, database, containers or workflows during a release.
GitHub Actions asks the VM to process a commit SHA; it never sends PHP, shell commands or a tree.
The VM fetches production using its own **read-only** GitHub deploy key. It accepts only a single
request-only child of the current deployed lineage. The GitHub environment key cannot open a shell.
The 7 allowed files include executable templates, so require trusted production writers and review
changes to all seven, the request, and the workflow. A file allowlist cannot guarantee payment behavior.

The existing live data/services.php is **never a deployment target**. The 13 landing
pages plus the homepage and 12 brand pages are verified. Carrier Lite, Samsung Knox
and Motorola Info use the existing homepage menu, not new service records.
The server preserves the existing service price block, offer and order form during
the template merge. Public menu entries, prices, service form codes, and guest
checkout links must match the pre-release snapshot or activation rolls back.

## First setup (operator, not an Actions job)

1. On the VM identify the actual Compose app and durable host directory:

       docker ps --format '{{.Names}} {{.Image}}'
       docker inspect -f '{{json .Mounts}}' APP_CONTAINER

   The supplied adapter requires a durable directory bind at /var/www/html. The repository's stock
   Dockerfile **copies** its source and does not meet that requirement. If the running app uses
   image-only code, individual file mounts or another layout, stop before creating keys. Do not
   mount a Git checkout over production, copy into a running container, or rebuild/restart the stack.
   Have the site owner prepare an adapter for the actual persistent release layout on staging first.
   The root and its path components and target directories must be root-owned and not writable by
   group/others. Do not change ownership of the running site to satisfy this test. Confirm the
   article service can still write its own file. Verify the web server denies access to scripts
   and data; review the live checkout, guest, analytics and consent differences in staging.
   Require Debian/Ubuntu, Git, PHP CLI matching production, Node, Python 3.10+ with python3-lxml,
   sudo, curl, Docker, OpenSSH, and inbound connectivity via the existing approved SSH path.
   Do not open new public ports. Check OS Login/sshd permits restricted local authorized_keys.

2. From a trusted admin workstation, generate a **new** inbound identity and transfer only the
   public file to the VM. Never use the article key. Keep private keys out of chat, Git and logs.

       ssh-keygen -t ed25519 -N '' -f ./imeihub-frontend -C gha-frontend

   On the VM, in a root shell, create the independent outbound read-only identity once:

       install -d -m 700 /var/lib/imeihub-frontend
       cd /var/lib/imeihub-frontend
       ssh-keygen -t ed25519 -N '' -f reader -C imeihub-frontend-reader
       cat reader.pub

   Add reader.pub under [Deploy keys](https://github.com/minerelx168-sketch/imeihub/settings/keys)
   with **Allow write access off**. Put the github.com Ed25519 public host entry from
   [GitHub's published host keys](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/githubs-ssh-key-fingerprints)
   in /var/lib/imeihub-frontend/known_hosts. Check its fingerprint independently. Do not turn off host checking.

3. From an audited production checkout **outside the served site**, run once on the VM,
   substituting the real app name, canonical host site path and absolute inbound public key path:

       sudo bash scripts/frontend/install-vm.sh imeihub-app-1 /opt/imeihub /absolute/imeihub-frontend.pub

   The installer checks mounts and GETs, installs locked root-owned scripts, creates gha-frontend
   with one forced SSH command and one passwordless no-argument helper. It does not publish pages.
   Confirm the account has no additional access via cloud metadata, password, sudo or Docker.
   Keep /var/lib/imeihub-frontend private. If setup fails, inspect partial state before retrying.
   Installed code is not automatically replaced from Git. Review and update it separately if needed.

4. Create [environment imeihub-frontend](https://github.com/minerelx168-sketch/imeihub/settings/environments)
   with **selected branches: production only**, no tags. Use deployment reviewers where available.
   Set environment variable IMEIHUB_FRONTEND_HOST_KEY to the verified VM host public key
   (ssh-ed25519 and its base64 field, no comment). Upload the inbound private key from the
   workstation directly into the environment, for example:

       gh secret set IMEIHUB_FRONTEND_KEY --repo minerelx168-sketch/imeihub --env imeihub-frontend < ./imeihub-frontend

   Never create this as a global or article secret. If restrictions cannot be configured, stop.

## Operate through GitHub

Change only [.github/frontend-request](../../.github/frontend-request) on production, one
newline-terminated line per single-parent commit. A normal frontend or article commit does not deploy.

- **check** — syntax only; no VM, no secrets. Also the default for workflow/tool edits.
- **plan** — VM checks the running app, merges the last deployed baseline (initially ff1361f)
  with actual live files, lints and saves a private candidate. No web writes. Copy the 64 hex
  characters after Plan from the [run](https://github.com/minerelx168-sketch/imeihub/actions/workflows/deploy-frontend.yml).
  If already current, skip deploy. To repeat plan after another commit, write check then plan.
- Review the candidate under /var/lib/imeihub-frontend/review/DIGEST against the seven live paths.
  Check guest and logged-in flows on staging, availability, prices, forms, consent, GA4 and checkout
  without submitting a real order. On VM drift, only after review, the operator must create an empty
  file named approved in that exact review directory. Conflicts require reconciliation before retry.
- **deploy DIGEST** — replace DIGEST with that exact plan hash. The VM checks HEAD, candidate and
  current files again, backs up the seven destinations only, and replaces each file atomically
  (not a transaction across all seven). It gracefully reloads Apache for OPcache, checks login,
  top-up and home, and verifies all 26 public pages plus assets and sitemap. Changes to expected
  questions, codes or URLs require updating the verification manifest on the VM and in Git first.

On failure during activation, the VM attempts to restore the seven originals in reverse order,
reload and repeat health checks. Independent verification failure on GitHub **after** activation
does not roll back. Check the VM's last and pending markers and live URLs before retrying.
If interrupted, stop publishing; restore only the recorded seven paths from releases/SHA using
before.json (null means originally absent), reload gracefully, verify the prior site and only then
clear pending. Keep previous release backups private. Never deploy with a full-tree sync.
