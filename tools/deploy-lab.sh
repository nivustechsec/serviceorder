#!/bin/sh
# Copia o plugin para o GLPI 11 do lab (contêiner glpi-11 no servidor de teste) e instala/atualiza.
# Uso (Git Bash, na pasta projeto/): sh tools/deploy-lab.sh
# Backup do banco glpi11 antes de cada implantação em ~/backups no servidor.
set -eu
cd "$(dirname "$0")/.."
HOST=${HOST:-servidor-teste}
CT=${CT:-glpi-11}
DB=${DB:-glpi11}
P=/usr/share/glpi/plugins/serviceorder
sh tools/check-version.sh
ssh "$HOST" "docker exec mariadb sh -c 'mariadb-dump -uroot -p\"\$MARIADB_ROOT_PASSWORD\" --single-transaction $DB' | gzip > ~/backups/${DB}_antes-serviceorder_\$(date +%F-%H%M%S).sql.gz"
tar --exclude=./tools --exclude=./docs --exclude=./.git --exclude=./.gitignore --exclude=./.gitattributes -cf - . | ssh "$HOST" "docker exec -i -u 0 $CT sh -c 'rm -rf $P && mkdir -p $P && tar -xf - -C $P && chown -R 48:48 $P'"
ssh "$HOST" "docker exec $CT sh -c 'for f in \$(find $P -name \"*.php\"); do php -l \$f >/dev/null || exit 1; done && echo lint-ok'"
ssh "$HOST" "docker exec glpi-11 sh -c 'kill -USR2 \$(cat /run/php-fpm/php-fpm.pid 2>/dev/null || pgrep -o php-fpm)'; docker exec -u 48 $CT php /usr/share/glpi/bin/console --no-interaction plugin:install serviceorder -u glpi --force; docker exec -u 48 $CT php /usr/share/glpi/bin/console --no-interaction plugin:activate serviceorder; docker exec -u 48 $CT php /usr/share/glpi/bin/console cache:clear | tail -1"
