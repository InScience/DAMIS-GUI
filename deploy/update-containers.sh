#!/usr/bin/env bash
# Updates the DAMIS containers on the midas.lt server to the newest images, without changing the code:
#
#   sudo deploy/update-containers.sh
#
# Ready-made images (MySQL) are pulled again, the own images (Apache, PHP, DamisService, AWStats) are rebuilt
# without cache on the newest base images, so they get the current Ubuntu/Debian security updates. Then the
# containers are recreated from the new images. Like every deployment it first makes a backup, refuses to run
# while an experiment is executing and ends with the smoke tests. See deploy/deploy.sh --update-images.
exec "$(dirname "${BASH_SOURCE[0]}")/deploy.sh" --update-images
