# Installing ImageManager on the Raspberry Pi

This guide installs the app on the Pi in Docker, behind the Caddy that is already there. Every step says **what it does**. Run the steps in order over SSH, and paste the output to Claude if anything looks wrong. Nothing here changes other things on the Pi (Gitea, the Pi's own Postgres and Redis, Caddy's other sites).

What you end up with: four containers (web app, scheduler, database, cache) that start by themselves after a reboot, reachable only through Caddy; a weekly backup bundle on the Pi that your PC copies; one script to update.

Two things to understand before you start:

- **`deploy/.env` holds the secrets of the app** (`APP_KEY` signs the login sessions, plus the database password). Photos are stored as plain files since M14, so losing the key does not lose photos, but it logs everyone out. Keep a copy of `deploy/.env` in your password manager (step 3). The weekly backup bundle also contains it, but a copy elsewhere is cheap.
- **Photos are plain files on the card** (in the app's `storage/app`, never reachable from the web). Anyone who gets onto the Pi or takes the card can read them, so secure the Pi: log in over SSH with a key and switch password login off (`PasswordAuthentication no` in `/etc/ssh/sshd_config`), use a strong password for your account, and do not leave the default user as it was. Encrypted backups with a separate key are a later step; disk encryption (LUKS) is possible if the card could be stolen, at the price of unlocking it after every reboot.
- **The SD card is the weak point.** Until the first backup bundle has been copied to your PC (step 12), your photos exist once, on the card.

## 1. Get the code

```bash
git clone https://github.com/Neebelwerfer/ImageManager.git ~/imagemanager
cd ~/imagemanager && git checkout main
```
*Copies the project into `~/imagemanager` and uses the `main` branch. If the repository is private, GitHub will ask for a login; tell Claude and we set up a read-only deploy key instead.* The scripts expect the project at `~/imagemanager`.

## 2. Write the settings file

```bash
cd ~/imagemanager/deploy
cp .env.example .env
nano .env
```
*Creates your private settings file (it is never committed to git). Fill in:*

- `APP_KEY=` the output of: `echo "base64:$(openssl rand -base64 32)"`
- `DB_PASSWORD=` the output of: `openssl rand -hex 24`
- `APP_URL=` the address people will type, e.g. `http://192.168.1.50` (the Pi's address on your home network; no slash at the end)
- leave the rest as it is. `APP_PORT=8090` is free on your Pi (8080 is not).

Save in nano with `Ctrl+O`, `Enter`, leave with `Ctrl+X`.

## 3. Keep a safe copy of the settings

Copy the whole content of `deploy/.env` into your password manager (or another safe place that is **not** the Pi). It holds the app's secrets.

## 4. Build and start

```bash
cd ~/imagemanager/deploy
docker compose build
docker compose up -d
docker compose ps
```
*`build` makes the app image from the code (the first time takes a while on a Pi: it installs PHP packages and builds the web assets; later builds reuse most of it). `up -d` starts the four containers in the background. `ps` shows them: `app` and `db` should say `healthy` after a minute.*

## 5. Create the database tables

```bash
docker compose exec app php artisan migrate --force
```
*Builds the empty database structure. Safe to repeat.*

## 6. Create the first user

```bash
docker compose exec app php artisan user:make
```
*Asks for a name, an email, whether the user is an admin, and a password. Make yourself admin first. Other family members: run it again for each.*

## 7. Check it answers on the Pi itself

```bash
curl -I http://127.0.0.1:8090/login
```
*Should print `HTTP/1.1 200 OK`. The app is only reachable from the Pi itself for now (on purpose); Caddy comes next.*

## 8. Let Caddy forward to it

Your Caddyfile is empty today, so it only needs this:

```bash
sudo nano /etc/caddy/Caddyfile
```
```
:80 {
    reverse_proxy 127.0.0.1:8090
}
```
```bash
sudo systemctl reload caddy
```
*Tells Caddy: anything arriving on port 80 goes to the app. Caddy adds the visitor's real address, which the app uses for the login activity. `reload` applies it without dropping anything.* If the file is not empty by the time you do this, send Claude its content first so the block is added next to what is there.

## 9. Open it

On a phone or PC on the home network: `http://<the Pi's address>/` and log in. Through WireGuard the same address works.

## 10. Reboot test

```bash
sudo reboot
```
*After about a minute, open the address again. The app must be back without any command from you. If not, run `docker compose ps` in `~/imagemanager/deploy` and paste it to Claude.*

## 11. The weekly backup on the Pi

```bash
mkdir -p ~/.config/systemd/user
cp ~/imagemanager/deploy/systemd/imagemanager-backup.* ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now imagemanager-backup.timer
sudo loginctl enable-linger "$USER"
systemctl --user list-timers | grep imagemanager
```
*Installs a timer that runs the backup every Sunday at 03:00 (and after the next start if the Pi was off). `enable-linger` lets it run without you being logged in. The last line shows the next run.* Try it once now:

```bash
~/imagemanager/deploy/backup.sh
ls -lh ~/imagemanager-backups
```
*Writes one bundle (database, photos, settings) to `~/imagemanager-backups` and keeps the newest four.*

## 12. Copy the backups to your PC

Once, on the PC (PowerShell). Replace `pi` with the Pi's address or SSH name:

```powershell
ssh pi echo ok          # must work WITHOUT asking for a password (set up an SSH key if it asks)
cd <path to the project>\deploy\pc
.\pull-backups.ps1 -PiHost pi -LocalDir D:\ImageManagerBackups
.\register-task.ps1 -PiHost pi -LocalDir D:\ImageManagerBackups
```
*The first command checks the key login. The second copies the bundles now. The third creates a weekly task (Sunday 10:00, or as soon as the PC is on if it was off) that does it again.* Check that a `.tar` file is now in `D:\ImageManagerBackups`.

## 13. Update later

```bash
~/imagemanager/deploy/update.sh
```
*Makes a backup first, fetches the new code, builds, migrates, restarts, and waits until the app answers. If the migration fails, it stops and the old version keeps running. `--force` rebuilds even if nothing is new.*

## 13b. The one-off update to M14 (plain files, date taken): start the photo library fresh

M14 stores photos as plain files and orders by date taken. The old encrypted files cannot be read by the new version, so this update discards the old library: **every image, including the Recently deleted ones, and every stored file, is removed; users, folders, categories and tags stay, the folders end up empty and you upload again.** Old backup bundles are not kept for this run (their photos cannot be shown again).

Before you start: `df -h` (the update's own backup needs about twice the size of the library free, on top of the bundles it keeps), and copy the newest bundle to your PC if you want the old photos kept somewhere (they stay encrypted and unreadable by the app).

```bash
cd ~/imagemanager/deploy
docker compose exec app php artisan down
./update.sh
docker compose exec app php artisan images:discard-all
docker compose exec app php artisan up
```
*`down` puts the app in maintenance mode (the health check still answers); `update.sh` backs up, fetches, builds and migrates (existing rows get a date taken = their upload time); `images:discard-all` shows the counts and asks you to type DISCARD; `up` opens the app again.* `update.sh` follows the branch in `UPDATE_BRANCH` (default `main`): until the merge in M8, set it to `untangle` in `deploy/.env`.

Going back to the old version is only possible before the discard (`docker tag imagemanager:previous imagemanager:local`, then `docker compose up -d`); afterwards the old version would show no photos.

## 13c. Big photos (60 MB originals): three server values

One upload is a 60 MB original plus an 8 MB scaled copy, a thumbnail and form data (about 69 MB). The repo's `deploy/docker-compose.yml` now sets these three to `80M` (they were `64M`), so the normal update (`./update.sh`, which pulls the branch and recreates the container) brings them. Do not edit that file by hand on the Pi, or the update's fast-forward pull will refuse. Check afterwards with `docker compose exec app php -i | grep -E 'post_max_size|upload_max_filesize'`. PHP's `memory_limit` of 256 MB stays: since M14 files are streamed to disk and an upload no longer holds the file in memory. Tested 2026-12-27 with the same base image and these values: one 60 MB upload with its copies passed, three at once passed, an 85 MB file got HTTP 413. A request over the limit is cut off by nginx and the browser then shows only "Network error" (it gets no reason), so keep the three values above the real maximum. While uploading, nginx keeps each request in a temporary file on the card, so a 600-photo batch needs a little free space beyond the photos themselves.

The upload page sends several small images at once and big ones one at a time (`UPLOAD_BUDGET_POINTS` in `deploy/.env`, default 6; raise it only if the Pi stays calm).

## 14. Restore from a bundle (if the card dies or something breaks)

On a fresh Pi: do steps 1 and 4's `docker compose build`, but for step 2 use the settings file from the bundle: `tar -xf imagemanager-....tar env && cp env ~/imagemanager/deploy/.env`. Then:

```bash
cd ~/imagemanager/deploy && docker compose up -d
./restore.sh /path/to/imagemanager-....tar
```
*Asks you to type RESTORE, then replaces the database and photos with the bundle's. It refuses a damaged bundle and refuses if the key does not match (the key keeps the login sessions valid).*

**A bundle made before M14 holds encrypted photos** (base64 text). This version cannot show them: restoring such a bundle gives back the database but every photo is broken. Use it only for the database, then run `php artisan images:discard-all` (see the M14 step below) and upload again.

## 15. Measure the speed (for the plan)

Fill this in and send it to Claude:

| What | Result |
|---|---|
| Upload 20 photos from your PC: seconds from pressing Upload to "Finished" | |
| Open a folder of about 100 photos: seconds until the pictures are there | |
| While uploading, in a second SSH window: `docker stats --no-stream` | CPU and memory of each container |
| `vcgencmd measure_temp` during the upload | |

## Troubleshooting

```bash
cd ~/imagemanager/deploy
docker compose ps                      # which containers run and are healthy
docker compose logs --tail=100 app     # what the web app says
docker compose logs --tail=50 scheduler
docker compose restart app             # restart just the web app
```
**Never run `docker compose down -v`**: the `-v` deletes the database and photo volumes. `docker compose down` (without `-v`) stops everything and keeps the data.
