# SuiteCRM for the integration tests: an official release baked into php:8.3-apache, nothing else. One build target per
# major version, suitecrm-7 and suitecrm-8, on the same PHP, so that a test's result differs by SuiteCRM only.
# No cron, LDAP, proxying or OAuth keys: the tests drive the add-on, not SuiteCRM's own services. The installer runs
# per test run (run by the tests, against the run's own database), so the image holds no database settings.
FROM php:8.3-apache AS php

# System libs for the PHP extensions SuiteCRM needs, unzip/curl for the release download, and procps for the tests,
# which wait for the add-on's background sender (pgrep) and stop it (pkill).
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libxml2-dev libicu-dev libtidy-dev libonig-dev \
        unzip curl ca-certificates procps \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql gd zip intl mbstring soap opcache tidy \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

COPY php/suitecrm.ini /usr/local/etc/php/conf.d/zzz-suitecrm.ini
# Test only: Apache's opcache re-checks a script every 2 s by default, so a hook file the PHP command line writes
# (a subscription saved by a test) would be read stale for that long.
COPY php/zzzz-konnek-test.ini /usr/local/etc/php/conf.d/zzzz-konnek-test.ini

# The SuiteCRM 7 release zip holds one folder, the whole web root: Apache serves all of it (see suitecrm-7.conf).
FROM php AS suitecrm-7
# No default: run-integration-tests.sh names the version, so it is written down once.
ARG SUITECRM_VERSION
COPY apache/suitecrm-7.conf /etc/apache2/sites-available/000-default.conf
RUN set -eux; \
    curl -fSL "https://github.com/SuiteCRM/SuiteCRM/releases/download/v${SUITECRM_VERSION}/SuiteCRM-${SUITECRM_VERSION}.zip" -o /tmp/suitecrm.zip; \
    unzip -q /tmp/suitecrm.zip -d /tmp/suitecrm; \
    rm -rf /var/www/html /tmp/suitecrm.zip; \
    mv "/tmp/suitecrm/SuiteCRM-${SUITECRM_VERSION}" /var/www/html; \
    test -f /var/www/html/install.php; \
    chown -R www-data:www-data /var/www/html
EXPOSE 80

# The SuiteCRM-Core release zip is flat: bin/console and public/ at its root; Apache serves public/ (see suitecrm.conf).
FROM php AS suitecrm-8
ARG SUITECRM_VERSION
COPY apache/suitecrm.conf /etc/apache2/sites-available/000-default.conf
RUN set -eux; \
    curl -fSL "https://github.com/SuiteCRM/SuiteCRM-Core/releases/download/v${SUITECRM_VERSION}/SuiteCRM-${SUITECRM_VERSION}.zip" -o /tmp/suitecrm.zip; \
    rm -rf /var/www/html/*; \
    unzip -q /tmp/suitecrm.zip -d /var/www/html; \
    rm /tmp/suitecrm.zip; \
    test -f /var/www/html/bin/console; test -f /var/www/html/public/legacy/index.php; \
    chown -R www-data:www-data /var/www/html
EXPOSE 80
