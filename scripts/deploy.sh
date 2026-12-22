#!/bin/sh

set -e

if [ "$#" -lt 1 ] || [ "$#" -gt 2 ]; then
  echo "Usage: ./deploy.sh <action> [site]"
  echo "Deployment split by action, on one site (domain) if given"
  exit 1
fi

ACTION=$1
SITE=$2

case "$ACTION" in
  maint0|maint1|dump|updb|cim|localupd|cr|ver|rm) ;;
  *) echo "Unknown action: $ACTION"; exit 1 ;;
esac

BASEPATH=/opt/drupal

# Without site, drush targets the default site.
drush_site() {
  if [ -n "$SITE" ]; then
    drush-www --uri "$SITE" "$@"
  else
    drush-www "$@"
  fi
}

if [ "$ACTION" = "maint1" ]; then
    drush_site maint:set 1
fi
if [ "$ACTION" = "dump" ]; then
    # Pour éviter le timeout de Azure
    drush_site sql:dump --gzip --result-file=$BASEPATH/storage/premep${SITE:+-$SITE}.sql --structure-tables-list=cache,cache_* &
    DRUSH_PID=$!

    # Keepalive pendant que drush tourne évite le timeout
    while kill -0 $DRUSH_PID 2>/dev/null; do
        echo "... dumping"
        sleep 5
    done

    # Récupérer le code de retour de drush
    wait $DRUSH_PID
fi
if [ "$ACTION" = "updb" ]; then
    drush_site updatedb
fi
if [ "$ACTION" = "cim" ]; then
    drush_site config:import -y
fi
if [ "$ACTION" = "localupd" ]; then
    drush_site locale:update &
    DRUSH_PID=$!
    while kill -0 $DRUSH_PID 2>/dev/null; do
        echo "... locale update running"
        sleep 5
    done
    wait $DRUSH_PID
fi
if [ "$ACTION" = "maint0" ]; then
    drush_site maint:set 0
fi
if [ "$ACTION" = "cr" ]; then
    drush_site cache:rebuild
fi

if [ "$ACTION" = "rm" ]; then
    rm $BASEPATH/web/deploy.php
fi

echo "$ACTION-$APP_VERSION" > $BASEPATH/storage/private/deployed_step
