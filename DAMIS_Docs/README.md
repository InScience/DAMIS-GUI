# DAMIS – Updating and Checking the Server

Run all commands on the server, in the `~/DAMIS-GUI` directory (`cd ~/DAMIS-GUI`).
An update refuses to run while an experiment is being calculated; then try again a few minutes later.

## Update the system

Run this after changes were pushed to GitHub (`master` of DAMIS-GUI, DAMIS_WebService or DAMIS):

    sudo deploy/deploy.sh

It downloads the new code, makes a backup, rebuilds and restarts the system and checks it.
It succeeded when the last line is `[deploy] done`. Do not run `git pull` yourself, the script does it.

## Update the containers (security updates)

About once a month, or after a security notice:

    sudo deploy/update-containers.sh

Same checks as above. It takes about 5 minutes; the site is down only for a minute or two at the end.

## Check that everything works

    sudo docker compose ps

All containers should be `Up`, and `damis-service` `(healthy)`. Then open https://damis.midas.lt, copy a
standard experiment ("Eksperimentai" → "Pavyzdiniai eksperimentai") and run it: it should finish within about a minute.

If something is wrong, the logs show why:

    sudo docker compose logs --tail 50 php
    sudo docker compose logs --tail 50 damis-service

## Backups

In `/var/backups/damis/` (root only): `daily/` every night at 03:15, `deploy/` before every update.
Both are kept 30 days and removed automatically. Check that they run:

    sudo ls -l /var/backups/damis/daily/
    sudo tail /var/log/damis-backup.log

Make a backup now: `sudo deploy/backup.sh`. Copying and restoring: [README](../README.md), section "Backups".

## Completed updates

- [Upgrade_Report_v1_2025.pdf](Upgrade_Report_v1_2025.pdf) – version 1 (2025): PHP 5.4 / Symfony 2.8 → PHP 8.4 / Symfony 6.4
- [Upgrade_Report_v2_2026.pdf](Upgrade_Report_v2_2026.pdf) – version 2 (2026): PHP 8.5 / Symfony 7.4, MySQL 8.4, Docker
- [Review_Changes_2026-12.md](Review_Changes_2026-12.md) – fixes after the review, December 2026
