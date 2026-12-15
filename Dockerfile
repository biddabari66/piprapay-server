FROM php:8.2-apache
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev libcurl4-openssl-dev libonig-dev libmagickwand-dev unzip \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd zip intl bcmath mbstring curl \
 && pecl install imagick && docker-php-ext-enable imagick \
 && a2enmod rewrite headers remoteip \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && printf 'SetEnvIf X-Forwarded-Proto "https" HTTPS=on\nRemoteIPHeader X-Forwarded-For\nServerName localhost\n' > /etc/apache2/conf-enabled/proxy.conf \
 && printf 'upload_max_filesize=16M\npost_max_size=20M\nmemory_limit=256M\nmax_execution_time=120\nexpose_php=Off\n' > /usr/local/etc/php/conf.d/piprapay.ini \
 && rm -rf /var/lib/apt/lists/*
COPY app/ /opt/piprapay/
COPY bridge/ /opt/bridge/
RUN cp /opt/bridge/sms-bridge.conf /etc/apache2/conf-enabled/sms-bridge.conf
COPY start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh
CMD ["/usr/local/bin/start.sh"]
