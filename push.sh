#!/usr/bin/env bash
# Push proyek ke https://github.com/Josi15/Rekayasa-Perangkat-Lunak
# Jalankan dari dalam folder proyek:  bash push.sh

set -e

REPO_URL="https://github.com/Josi15/Rekayasa-Perangkat-Lunak.git"
BRANCH="main"
COMMIT_MSG="${1:-Initial commit}"

# Pastikan ini repo git
if [ ! -d .git ]; then
  git init
fi

# Buat .gitignore kalau belum ada
if [ ! -f .gitignore ]; then
  printf "node_modules/\n.env\n" > .gitignore
  echo "[info] .gitignore dibuat"
fi

# Pastikan branch main
git branch -M "$BRANCH"

# Set remote origin (tambah atau perbarui)
if git remote get-url origin >/dev/null 2>&1; then
  git remote set-url origin "$REPO_URL"
else
  git remote add origin "$REPO_URL"
fi

# Stage dan commit (lewati kalau tidak ada perubahan)
git add .
if git diff --cached --quiet; then
  echo "[info] Tidak ada perubahan baru untuk di-commit"
else
  git commit -m "$COMMIT_MSG"
fi

# Push; kalau ditolak karena repo remote sudah berisi file, gabungkan dulu
if ! git push -u origin "$BRANCH"; then
  echo "[info] Push ditolak, mencoba menggabungkan dengan isi repo remote..."
  git pull origin "$BRANCH" --rebase --allow-unrelated-histories
  git push -u origin "$BRANCH"
fi

echo "[selesai] Berhasil push ke $REPO_URL"
