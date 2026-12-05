# Версия PHP задаётся из .env (PHP_VERSION) через build.args в compose.
# Для старых сайтов на MODX 2 можно собрать образ с 7.4 / 8.0 / 8.1.
ARG PHP_VERSION=8.2
FROM php:${PHP_VERSION}-fpm

# UID/GID пользователя на хосте. Нужны, чтобы файлы, созданные php-fpm
# и CLI-скриптами внутри bind-mount ./site, принадлежали разработчику,
# а не root (актуально для Linux-хостов с rootful Docker).
ARG APP_UID=1000
ARG APP_GID=1000

RUN apt-get update && apt-get install -y \
    nginx supervisor git unzip curl passwd \
    default-mysql-client \
    libzip-dev libpng-dev \
    libssl-dev \
    && docker-php-ext-install pdo_mysql zip gd ftp \
    && rm -rf /var/lib/apt/lists/*

# Приводим www-data к UID/GID хоста до создания файлов.
RUN groupmod -o -g "${APP_GID}" www-data \
    && usermod -o -u "${APP_UID}" -g "${APP_GID}" www-data

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/root/.composer
ENV PATH="${COMPOSER_HOME}/vendor/bin:${PATH}"
# Composer 2.10+ блокирует пакеты с security advisories (в т.ч. league/flysystem 2.x —
# зависимость MODX 3). --global пишет в $COMPOSER_HOME/config.json и действует на
# все команды, включая create-project; `composer global config` писал бы только в
# composer.json глобального проекта Gitify.
RUN composer config --global policy.advisories.block false \
    && composer global require modmore/gitify:^2 symfony/yaml:^5.4 --no-interaction

# Debian-пакет nginx включает sites-enabled/default (listen 80 default_server,
# index.html без index.php): он перехватывал бы все запросы и отдавал 403.
RUN rm -f /etc/nginx/sites-enabled/default
COPY site.conf /etc/nginx/conf.d/default.conf
COPY app.conf /etc/nginx/app.conf
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf

WORKDIR /var/www/html
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]