#!/bin/sh
# Copia o plugin para o GLPI 11 do lab (contêiner glpi-11 no servidor de teste) e instala/atualiza.
# Uso (Git Bash, na pasta do repositório): sh tools/deploy-lab.sh
#   PKG=dist/serviceorder-X.Y.Z.tar.bz2 sh tools/deploy-lab.sh   instala o pacote de release (teste do pacote)
# Backup do banco glpi11 antes de cada implantação em ~/backups no servidor.
set -eu
cd "$(dirname "$0")/.."
HOST=${HOST:-servidor-teste}
CT=${CT:-glpi-11}
DB=${DB:-glpi11}
P=/usr/share/glpi/plugins/serviceorder
sh tools/check-version.sh
ssh "$HOST" "docker exec mariadb sh -c 'mariadb-dump -uroot -p\"\$MARIADB_ROOT_PASSWORD\" --single-transaction $DB' | gzip > ~/backups/${DB}_antes-serviceorder_\$(date +%F-%H%M%S).sql.gz"
if [ -n "${PKG:-}" ]; then
    # Pacote de release: o conteúdo da pasta serviceorder/ do pacote, sem nada da pasta de trabalho.
    bzip2 -dc "$PKG" | tar -xOf - >/dev/null   # pacote íntegro antes de apagar a versão instalada
    bzip2 -dc "$PKG" | ssh "$HOST" "docker exec -i -u 0 $CT sh -c 'rm -rf $P && mkdir -p $P && tar -xf - -C $P --strip-components=1 && chown -R 48:48 $P'"
else
tar --exclude=./tools --exclude=./docs --exclude=./dist --exclude=./.git --exclude=./.gitignore --exclude=./.gitattributes -cf - . | ssh "$HOST" "docker exec -i -u 0 $CT sh -c 'rm -rf $P && mkdir -p $P && tar -xf - -C $P && chown -R 48:48 $P'"
fi
ssh "$HOST" "docker exec $CT sh -c 'for f in \$(find $P -name \"*.php\"); do php -l \$f >/dev/null || exit 1; done && echo lint-ok'"
ssh "$HOST" "docker exec glpi-11 sh -c 'kill -USR2 \$(cat /run/php-fpm/php-fpm.pid 2>/dev/null || pgrep -o php-fpm)'; docker exec -u 48 $CT php /usr/share/glpi/bin/console --no-interaction plugin:install serviceorder -u glpi --force; docker exec -u 48 $CT php /usr/share/glpi/bin/console --no-interaction plugin:activate serviceorder; docker exec -u 48 $CT php /usr/share/glpi/bin/console cache:clear | tail -1"
