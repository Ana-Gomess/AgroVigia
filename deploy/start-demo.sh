#!/bin/sh
set -eu

if [ -z "${DEMO_PASSWORD:-}" ]; then
  echo 'Defina DEMO_PASSWORD nas variáveis de ambiente da hospedagem.' >&2
  exit 1
fi

umask 077
printf '%s\n' "$DEMO_PASSWORD" | htpasswd -iB -c /etc/apache2/agrovigia-demo.htpasswd demo >/dev/null
chgrp www-data /etc/apache2/agrovigia-demo.htpasswd
chmod 640 /etc/apache2/agrovigia-demo.htpasswd
mkdir -p /var/www/agrovigia/storage
chown -R www-data:www-data /var/www/agrovigia/storage

cd /var/www/agrovigia
/opt/agrovigia-python/bin/python - <<'PY'
from pathlib import Path
from PIL import Image
from ai.saude_sintetica import generate

root = Path('storage/saude_sintetica')
for kind in ('ferida', 'termica'):
    folder = root / kind / 'teste'
    folder.mkdir(parents=True, exist_ok=True)
    for index in range(40):
        path = folder / f'{index:03}.png'
        if not path.exists():
            image, _ = generate(30000 + index, kind, index % 2 == 1)
            Image.fromarray(image).save(path)
PY
chown -R www-data:www-data /var/www/agrovigia/storage

php deploy/seed-demo.php
chown -R www-data:www-data /var/www/agrovigia/storage
exec apache2-foreground
