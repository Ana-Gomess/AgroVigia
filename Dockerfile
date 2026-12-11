FROM php:8.3-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends apache2-utils libonig-dev libsqlite3-dev python3 python3-venv \
    && docker-php-ext-install pdo_sqlite mbstring \
    && a2enmod headers \
    && rm -rf /var/lib/apt/lists/*

RUN python3 -m venv /opt/agrovigia-python \
    && /opt/agrovigia-python/bin/pip install --no-cache-dir numpy==1.26.4 Pillow==11.2.1 onnxruntime==1.22.0

WORKDIR /var/www/agrovigia
COPY . .
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/php-demo.ini /usr/local/etc/php/conf.d/agrovigia-demo.ini
RUN chmod +x deploy/start-demo.sh \
    && mkdir -p storage \
    && chown -R www-data:www-data storage \
    && sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf

ENV AGROVIGIA_PYTHON=/opt/agrovigia-python/bin/python \
    AGROVIGIA_LIGHT_AI=1 \
    PYTHONUNBUFFERED=1 \
    OMP_NUM_THREADS=1
EXPOSE 10000
CMD ["./deploy/start-demo.sh"]
