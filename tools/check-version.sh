#!/bin/sh
# Confere se a versão do setup.php aparece no README (cabeçalho e instalação) e no topo do CHANGELOG.
# Uso: sh tools/check-version.sh   (o deploy-lab.sh roda antes de publicar e para se algo estiver desatualizado)
set -eu
cd "$(dirname "$0")/.."
V=$(sed -n "s/.*PLUGIN_SERVICEORDER_VERSION', '\([^']*\)'.*/\1/p" setup.php)
[ -n "$V" ] || { echo "versão não encontrada no setup.php" >&2; exit 1; }
ERR=0
grep -q "Versão: \*\*$V\*\*" README.md || { echo "README.md: cabeçalho não está em $V" >&2; ERR=1; }
grep -q "serviceorder-$V\.tar\.bz2" README.md || { echo "README.md: comando de instalação não está em serviceorder-$V" >&2; ERR=1; }
OUTRA=$(grep -o "serviceorder-[0-9][0-9.]*[0-9]" README.md | grep -v "serviceorder-$V\$" | sort -u || true)
[ -z "$OUTRA" ] || { echo "README.md: versão antiga citada: $OUTRA" >&2; ERR=1; }
[ "$(grep -m1 '^## [0-9]' CHANGELOG.md | cut -d' ' -f2)" = "$V" ] || { echo "CHANGELOG.md: a primeira entrada não é $V" >&2; ERR=1; }
[ $ERR -eq 0 ] && echo "versão $V ok (setup.php, README, CHANGELOG)"
exit $ERR
