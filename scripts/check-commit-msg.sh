#!/usr/bin/env bash
# Vérifie qu'un message de commit suit Conventional Commits.
#   usage : check-commit-msg.sh <fichier-message>     (hook commit-msg)
#           check-commit-msg.sh --subject "<titre>"   (CI)
# Format : type(scope)?: description   — type parmi feat fix docs refactor chore test style perf build ci revert
set -euo pipefail

if [ "${1:-}" = "--subject" ]; then
  subject="${2:-}"
else
  subject="$(head -n1 "${1:?fichier de message attendu}")"
fi

# Commits générés par git : on les laisse passer.
case "$subject" in
  "Merge "*|"Revert \""*|"fixup! "*|"squash! "*) exit 0 ;;
esac

re='^(feat|fix|docs|refactor|chore|test|style|perf|build|ci|revert)(\([a-z0-9._-]+\))?!?: .+'
if ! [[ "$subject" =~ $re ]]; then
  cat >&2 <<MSG
✗ Message de commit invalide : « $subject »

Format attendu (Conventional Commits) :
  type(scope): description à l'impératif présent, en français, sans majuscule initiale ni point final

Types : feat fix docs refactor chore test style perf build ci revert
Exemples : feat(app): ajoute l'écran de pointage
           fix(server): corrige la durée de vie du code de connexion
MSG
  exit 1
fi
if [ "${#subject}" -gt 100 ]; then
  echo "✗ Titre trop long (${#subject} > 100 caractères) : $subject" >&2
  exit 1
fi
