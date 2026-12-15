DAMIS-GUI
=========

Graphical user interface for Data Analysis and Mining Infrastructure for Scientists 

Running with Docker
=========

Services: `apache` (httpd 2.4, web server) → `php` (php-fpm 8.5, Symfony 7.4 LTS + Twig) → `mysql` (MySQL 8.4 LTS).

`docker compose up -d --build`, then open http://localhost:8080 (first start takes a few minutes, follow it with `docker compose logs -f php` until `[damis] Ready`).

On start the `php` container (`docker/php/entrypoint.sh`) does whatever is missing:
generates `config/services.yml` from `config/services.yml.dist`, links `web/` assets into `public/`,
runs `composer install` and the Encore build, upgrades the database schema, runs migrations,
dumps JS routes and starts cron (for `experiment:execute` jobs managed at `/cron`).

Database: on the first start (empty `mysql_data` volume) MySQL loads `sql/sql_structure.sql` + `sql/data.sql`.
To use real data instead, put a dump (`*.sql` or `*.sql.gz`) into `docker/mysql/import/` before the first start
(or re-seed with `docker compose down -v && docker compose up -d`). MySQL is exposed on `localhost:3307` (damis/damis).

Sample users have legacy password hashes, set a new password to log in:
`docker compose exec php bin/console fos:user:change-password admin <password>`

Ports, credentials and `APP_ENV` can be overridden via variables in a `.env` file (see `docker-compose.yml`).
Console: `docker compose exec php bin/console <command>`.

Tests
=========

Run in the running Docker environment:

- `docker compose exec -u www-data php vendor/bin/phpunit` - functional and unit tests (`tests/`) against the
  `damis_test` database, recreated on every run (`DAMIS_TEST_KEEP_SCHEMA=1` keeps it for single tests);
- `docker compose exec -u www-data -e SMOKE_USER=<admin> -e SMOKE_PASSWORD=<password> php bash tests/smoke/smoke.sh`:
  HTTP smoke test through Apache (all pages, login, dataset upload and conversions) as an administrator;
- `docker compose exec -u www-data php php tests/smoke/damis-service.php` - every DamisService operation over SOAP.

GitHub Actions (`.github/workflows/ci.yml`) run all three on every push and pull request with a fresh
`docker compose up --build`, together with InScience/DAMIS and InScience/DAMIS_WebService (the branch of the
same name when it exists, otherwise the default branch), plus `composer audit` and `npm audit` (also weekly).

If the "Dependency audit" job fails with no code change (typically the Monday scheduled run), a new
vulnerability (CVE/GHSA advisory) was published for a locked dependency. The failing step (`composer audit`
or `npm audit`) names the package, its dependency path and the advisory. To fix it, update the lock file
in the running Docker environment and commit it:

- npm: `docker compose exec -u www-data php npm audit fix --package-lock-only`, then
  `docker compose exec -u www-data php npm audit --package-lock-only --audit-level=high` must pass;
- Composer: `docker compose exec -u www-data php composer update <vendor/package> --with-all-dependencies`, then
  `docker compose exec -u www-data php composer audit --locked`.

Check that the frontend still builds (`npm run build`) and the tests pass. If `audit fix` cannot reach the fixed
version because a parent package pins the old one, force it with `overrides` in `package.json`; if no fixed
version exists yet for a Composer package, list the advisory with a reason in `config.audit.ignore` in
`composer.json` until there is one.

Deployment (damis.midas.lt)
=========

**Short guide for administrators** (how to update and check the server, and the list of completed changes):
[`DAMIS_Docs/`](DAMIS_Docs/README.md). The details are below.

Production runs the same Docker stack with `docker-compose.prod.yml` on top: `APP_ENV=prod`, https on port 443
with the server's certificate (http redirects to it, except `/uploads/` and requests between the containers),
secrets from `.env`, no Mailpit, rotated container logs. MySQL and DamisService are published
on localhost only. The server's `.env` (gitignored, mode 600, template `deploy/docker.env.example`) sets
`COMPOSE_FILE`, so `sudo docker compose ...` in `~/DAMIS-GUI` always uses both files. The sibling checkouts of
InScience/DAMIS_WebService and InScience/DAMIS next to `DAMIS-GUI` are built into the `damis-service` image.

Prerequisite: Docker Engine with the compose plugin, from Docker's repository:

    sudo install -m 0755 -d /etc/apt/keyrings
    sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    echo "deb [signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo $VERSION_CODENAME) stable" \
      | sudo tee /etc/apt/sources.list.d/docker.list
    sudo apt-get update && sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

**Switch from the host installation (once):** `sudo deploy/switch-to-docker.sh`. While the site still runs, it backs up
the database, uploads, `services.yml` and the www-data crontab into `/var/backups/damis/<timestamp>-switch/`,
creates `.env` (random passwords, the certificate files of the Apache https site), builds the images, the PHP
dependencies and the frontend. Then, with a few minutes of downtime, it stops the host Apache, the www-data crontab
and MySQL, imports a fresh dump into the mysql container, rewrites the host paths of the cron jobs (`/cron` page),
starts the stack and checks https and DamisService. If anything fails after Apache was stopped, it starts the host
installation again by itself. The host services stay installed (disabled); on damis.midas.lt they were removed
afterwards, so the backups below and a VM snapshot are the way back.

**Updates:** `sudo deploy/deploy.sh` pulls origin/master of all three repositories (missing ones are cloned), backs up
the database, uploads and configuration into `/var/backups/damis/deploy/<timestamp>/`, rebuilds the images, the PHP
dependencies (without dev packages) and the frontend, restarts the containers (the php container migrates the
database and rewrites the crontab on start) and ends with smoke tests (https, every DamisService operation over
SOAP). `--no-pull` deploys the checkouts as they are. It refuses to run while an experiment is executing. With an
administrator account it also runs `tests/smoke/smoke.sh`; the password is typed, never put on a command line:

    export SMOKE_USER=<admin>; read -rsp 'password: ' SMOKE_PASSWORD; export SMOKE_PASSWORD
    sudo --preserve-env=SMOKE_USER,SMOKE_PASSWORD deploy/deploy.sh

**Updating the containers:** `sudo deploy/update-containers.sh` brings the containers up to date without changing the
code. The ready-made images (MySQL) are pulled again and the own images (Apache, PHP, DamisService, AWStats) are rebuilt
without cache on the newest base images, so the packages inside them get the current security updates; then the
containers are recreated. It is a deployment with `--update-images` (backup first, refused while an experiment runs,
smoke tests at the end) and takes longer than a normal one, because DamisService and the algorithms are compiled
again. The containers keep running during the build; the site is down only while they restart (a minute or two). Run it
about once a month, or after a security notice for Ubuntu, Debian, PHP, Apache or MySQL. Every deployment then
removes the images that were replaced (`docker image prune`).

Backups: see the next section.

Everyday commands, in `~/DAMIS-GUI`: `sudo docker compose ps`, `sudo docker compose logs -f php`,
`sudo docker compose exec -u www-data php bin/console <command>`.

Backups (damis.midas.lt)
=========

Backups are plain files on the server itself (the host), **not inside Docker**, in `/var/backups/damis/`
(readable by root only). They can be copied anywhere with ordinary tools.

    /var/backups/damis/
    ├── daily/20261204-031500/      daily backup, every night at 03:15
    └── deploy/20261210-101500/     backup made by every deployment (deploy/deploy.sh)

Both kinds are kept 30 days and then removed automatically.

Every backup directory contains:

| File | Content |
|---|---|
| `database.sql.gz` | Complete dump of the MySQL database (users, experiments, datasets, pages, settings) |
| `uploads.tar.gz` | Uploaded and generated files (`public/uploads`: datasets, experiment results) |
| `awstats.tar.gz` | Web statistics history |
| `services.yml`, `env` | Application configuration and the secrets file `.env` (passwords: keep the copies private) |
| `revisions.txt` | Git commit of each of the three repositories that was running |

The daily backup is `deploy/backup.sh`, started by `/etc/cron.d/damis-backup` (installed by `deploy/deploy.sh`).
Its log is `/var/log/damis-backup.log`; a backup that fails is removed, so every directory is complete. The number
of days kept is `BACKUP_KEEP_DAYS` (default 30). A backup can be made at any time:

    cd ~/DAMIS-GUI && sudo deploy/backup.sh            # into /var/backups/damis/daily/<date-time>/

Check that the backups run:

    sudo ls -l /var/backups/damis/daily/
    sudo tail /var/log/damis-backup.log

**Copying elsewhere.** Run on another computer (it needs SSH access to the server; `sudo` on the server reads the
root-only directory):

    rsync -a --rsync-path="sudo rsync" <user>@damis.midas.lt:/var/backups/damis/ ~/damis-backups/

or a single backup as one file:

    ssh <user>@damis.midas.lt 'sudo tar -C /var/backups/damis/daily -cf - 20261204-031500' > damis-20261204.tar

**Restoring** (on the server, in `~/DAMIS-GUI`, `B` = a backup directory):

    B=/var/backups/damis/daily/20261204-031500
    sudo docker compose stop php                     # no requests or cron jobs meanwhile
    sudo gzip -dc $B/database.sql.gz | sudo docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$MYSQL_DATABASE"'
    sudo tar -C public -xzf $B/uploads.tar.gz        # uploaded files
    sudo cat $B/awstats.tar.gz | sudo docker compose exec -T awstats tar -C /var/lib/awstats -xzf -   # statistics
    sudo docker compose start php

On a new server: install Docker and clone the three repositories (see "Deployment"), copy `$B/env` to
`~/DAMIS-GUI/.env` (and the HTTPS certificate files it names) and `$B/services.yml` to `~/DAMIS-GUI/config/`, check out the commits in `revisions.txt`,
start the stack with `sudo docker compose up -d --build` and restore as above.

Initial configuration
=========

Copy \config\services.yml.dist to \config\services.yml
Fill in services.yml with appopriate values.

For login to work:
project_domain (in services.yml) and local host name should be similar.
I.e. project_domain: .something and in hosts: 127.0.0.1 test.something

Test data
=========

Test data can be found in sql/data.sql file

Commands:
=========
To clear backend cache: \
`php bin/console cache:clear --env=prod &&  php bin/console cache:clear --env=dev` 

To build the entire project backend + frontend: \
`bash buildProject.sh`


