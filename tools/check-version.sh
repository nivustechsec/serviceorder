#!/bin/sh
# Confere se a versão do setup.php aparece nos READMEs em inglês e português (cabeçalho e instalação), no topo do
# CHANGELOG e, quando presente, no serviceorder.xml do catálogo de plugins do GLPI (número e link do pacote).
# Uso: sh tools/check-version.sh   (o deploy-lab.sh roda antes de publicar e para se algo estiver desatualizado)
set -eu
cd "$(dirname "$0")/.."
V=$(sed -n "s/.*PLUGIN_SERVICEORDER_VERSION', '\([^']*\)'.*/\1/p" setup.php)
[ -n "$V" ] || { echo "versão não encontrada no setup.php" >&2; exit 1; }
ERR=0
grep -q "Version: \*\*$V\*\*" README.md || { echo "README.md: cabeçalho não está em $V" >&2; ERR=1; }
grep -q "Versão: \*\*$V\*\*" README.pt-BR.md || { echo "README.pt-BR.md: cabeçalho não está em $V" >&2; ERR=1; }
for R in README.md README.pt-BR.md; do
    grep -q "serviceorder-$V\.tar\.bz2" $R || { echo "$R: comando de instalação não está em serviceorder-$V" >&2; ERR=1; }
    OUTRA=$(grep -oE "serviceorder-[0-9][0-9.]*[0-9](-[a-z]+\.[0-9]+)?" $R | grep -v "serviceorder-$V\$" | sort -u || true)
    [ -z "$OUTRA" ] || { echo "$R: versão antiga citada: $OUTRA" >&2; ERR=1; }
done
[ "$(grep -m1 '^## [0-9]' CHANGELOG.md | cut -d' ' -f2)" = "$V" ] || { echo "CHANGELOG.md: a primeira entrada não é $V" >&2; ERR=1; }
if [ -f serviceorder.xml ]; then
    grep -q "<num>$V</num>" serviceorder.xml || { echo "serviceorder.xml: falta a versão $V em <versions>" >&2; ERR=1; }
    grep -q "download/$V/serviceorder-$V\.tar\.bz2" serviceorder.xml || { echo "serviceorder.xml: falta o link do pacote $V" >&2; ERR=1; }
fi
[ $ERR -eq 0 ] && echo "versão $V ok (setup.php, READMEs, CHANGELOG, serviceorder.xml)"
exit $ERR
