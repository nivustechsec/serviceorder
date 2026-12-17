#!/bin/sh
# Gera o pacote de distribuição do plugin a partir da tag git da versão.
# Uso (Git Bash, na pasta do repositório): sh tools/build-release.sh [versão]
#   sem versão, usa a do setup.php. A tag com esse nome precisa existir (git tag -a X.Y.Z).
# Saída em dist/ (fora do git):
#   serviceorder-X.Y.Z.tar.bz2   pacote padrão de plugin GLPI
#   serviceorder-X.Y.Z.zip       mesmo conteúdo, para quem prefere zip
#   serviceorder-X.Y.Z.sha256    somas de verificação dos dois
#   notas-X.Y.Z.md               trecho do CHANGELOG da versão (notas do Release no GitHub)
# O conteúdo vem só da tag (nada do que não foi commitado entra); o que tem export-ignore no
# .gitattributes atual fica de fora (tools/, arquivos do git), também em tags antigas. Tudo dentro da pasta serviceorder/.
set -eu
cd "$(dirname "$0")/.."
KEY=serviceorder
V=${1:-$(sed -n "s/.*PLUGIN_SERVICEORDER_VERSION', '\([^']*\)'.*/\1/p" setup.php)}

git rev-parse -q --verify "refs/tags/$V" >/dev/null || { echo "ERRO: a tag $V não existe. Crie com: git tag -a $V -m \"Service Order $V\"" >&2; exit 1; }

# A versão dentro da tag precisa ser a mesma do nome da tag, e README/CHANGELOG da tag atualizados.
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
git show "$V:setup.php" > "$TMP/setup.php"
git show "$V:README.md" > "$TMP/README.md"
git show "$V:README.pt-BR.md" > "$TMP/README.pt-BR.md"
git show "$V:CHANGELOG.md" > "$TMP/CHANGELOG.md"
TV=$(sed -n "s/.*PLUGIN_SERVICEORDER_VERSION', '\([^']*\)'.*/\1/p" "$TMP/setup.php")
[ "$TV" = "$V" ] || { echo "ERRO: a tag $V tem setup.php com a versão $TV" >&2; exit 1; }
mkdir -p "$TMP/tools" && cp tools/check-version.sh "$TMP/tools/"
(cd "$TMP" && sh tools/check-version.sh)

mkdir -p dist
OUT=dist/$KEY-$V
rm -f "$OUT.tar.bz2" "$OUT.zip" "$OUT.sha256"
git archive --worktree-attributes --format=tar --prefix="$KEY/" "$V" | bzip2 -9 > "$OUT.tar.bz2"
git archive --worktree-attributes --format=zip -9 --prefix="$KEY/" -o "$OUT.zip" "$V"
(cd dist && sha256sum "$KEY-$V.tar.bz2" "$KEY-$V.zip" > "$KEY-$V.sha256")

# Conferência do pacote: arquivos obrigatórios presentes e nada de desenvolvimento.
LIST=$(tar -tjf "$OUT.tar.bz2")
for f in setup.php hook.php LICENSE README.md README.pt-BR.md CHANGELOG.md locales/pt_BR.mo locales/en_GB.mo locales/en_US.mo; do
    echo "$LIST" | grep -qx "$KEY/$f" || { echo "ERRO: falta $f no pacote" >&2; exit 1; }
done
if echo "$LIST" | grep -qE "^$KEY/(tools|docs|dist|screenshots|\.git)"; then
    echo "ERRO: arquivo de desenvolvimento no pacote:" >&2
    echo "$LIST" | grep -E "^$KEY/(tools|docs|dist|screenshots|\.git)" >&2
    exit 1
fi

# Notas do Release: a seção da versão no CHANGELOG da tag (sem o título).
awk -v v="$V" '
    $0 ~ "^## " v " " { on = 1; next }
    on && /^## / { exit }
    on { print }
' "$TMP/CHANGELOG.md" > "dist/notas-$V.md"
[ -s "dist/notas-$V.md" ] || { echo "ERRO: sem seção $V no CHANGELOG" >&2; exit 1; }

echo "pacote $V: $(echo "$LIST" | grep -vc '/$') arquivos"
ls -l "$OUT.tar.bz2" "$OUT.zip" | awk '{print "  " $5 " bytes  " $NF}'
cat "dist/$KEY-$V.sha256" | sed 's/^/  /'
