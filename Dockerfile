FROM php:8.1-apache

ENV DEBIAN_FRONTEND=noninteractive \
    LANG=ar_SA.UTF-8 \
    LC_ALL=ar_SA.UTF-8 \
    APACHE_DOCUMENT_ROOT=/var/www/html

RUN apt-get update && apt-get install -y --no-install-recommends \
      mariadb-server mariadb-client locales git \
      libpng-dev libjpeg62-turbo-dev libfreetype6-dev libzip-dev libicu-dev libonig-dev libxml2-dev \
      gettext ca-certificates curl \
    && sed -i 's/^# *ar_SA.UTF-8 UTF-8/ar_SA.UTF-8 UTF-8/; s/^# *en_US.UTF-8 UTF-8/en_US.UTF-8 UTF-8/' /etc/locale.gen \
    && locale-gen \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd zip intl gettext mbstring

# Gibbon core v30.0.03 is fetched from upstream at build time: this repo never carries
# Gibbon source, so nothing here is a fork and the GPLv3 LICENSE inside the app stays intact.
RUN curl -fsSL -o /tmp/gibbon.tar.gz https://github.com/GibbonEdu/core/archive/refs/tags/v30.0.03.tar.gz \
    && tar xzf /tmp/gibbon.tar.gz -C /var/www/html --strip-components=1 \
    && rm -f /tmp/gibbon.tar.gz \
    && rm -rf /var/www/html/i18n \
    && git clone --depth 1 https://github.com/GibbonEdu/i18n.git /var/www/html/i18n \
    && rm -rf /var/www/html/i18n/.git

COPY arabicize.php /opt/arabicize.php
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Bake the seeded Arabic database into the image, so a cold start only starts MariaDB
# and Apache instead of importing a dump on every boot.
RUN /usr/local/bin/entrypoint.sh build && rm -f /var/www/html/config.php

EXPOSE 80
CMD ["/usr/local/bin/entrypoint.sh"]
