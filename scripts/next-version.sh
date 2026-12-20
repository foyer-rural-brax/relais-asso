#!/usr/bin/env bash
# Calcule la prochaine version CalVer : vAAAA.M.MICRO (ex. v2026.12.0, puis v2026.12.1, puis v2027.1.0).
#   AAAA.M : année et mois (UTC) de la publication, mois SANS zéro initial (compatible semver/npm)
#   MICRO  : compteur de publications dans le mois, à partir de 0
# Source de vérité : les tags git. Variable NOW=AAAA-MM pour tester.
set -euo pipefail

now="${NOW:-$(date -u +%Y-%m)}"
year="${now%-*}"
month="$((10#${now#*-}))"          # retire le zéro initial
prefix="v${year}.${month}."

last="$(git tag --list "${prefix}*" | sed "s/^${prefix//./\\.}//" | grep -E '^[0-9]+$' | sort -n | tail -n1 || true)"
echo "${prefix}$(( ${last:--1} + 1 ))"
