# Build context: the repository root (see compose.yaml), because the model is
# exported from ml/ at build time.
#   docker build -f backend/Dockerfile -t phishing-backend .

# ---- Stage 1: export the scikit-learn bundles to PHP arrays -------------------
FROM python:3.11-slim AS export
WORKDIR /src
ENV PIP_NO_CACHE_DIR=1 PIP_DISABLE_PIP_VERSION_CHECK=1 \
    PIP_DEFAULT_TIMEOUT=120 PIP_RETRIES=10
COPY ml/requirements.txt ml/requirements.txt
RUN pip install -r ml/requirements.txt
COPY ml/url_utils.py ml/attacks.py ml/export_model.py ml/
COPY ml/models/ ml/models/
RUN python ml/export_model.py --out /export

# ---- Stage 2: runtime (PHP 8.3 + Apache, no Python) --------------------------
FROM php:8.3-apache AS runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev \
    && docker-php-ext-install -j"$(nproc)" intl opcache \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod headers
COPY backend/docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY backend/docker/apache.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/app
COPY backend/src/ src/
COPY backend/public/ public/
COPY --from=export /export/ models/
EXPOSE 80
# /health loads both models, so the first check also warms OPcache.
HEALTHCHECK --interval=10s --timeout=5s --start-period=30s --retries=5 \
    CMD php -r 'exit(@file_get_contents("http://localhost/health") === false ? 1 : 0);'
