FROM manticoresearch/manticore:32.1.3

RUN echo 'debconf debconf/frontend select Noninteractive' | debconf-set-selections && apt-get --fix-broken install -y && \
    apt-get update && apt-get install -y ca-certificates curl && \
    curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb && \
    dpkg -i /tmp/debsuryorg-archive-keyring.deb && \
    printf 'Types: deb\nURIs: https://packages.sury.org/php/\nSuites: noble\nComponents: main\nSigned-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg\n' > /etc/apt/sources.list.d/php.sources && \
    apt-get update && apt-get install -y nano unzip git php8.5-cli php8.5-mysql php8.5-curl php8.5-xml php8.5-mbstring \
    supervisor && rm -f /tmp/debsuryorg-archive-keyring.deb && rm -rf /var/lib/apt/lists/* && \
    mkdir /var/www && mkdir /var/www/localhost

RUN update-alternatives --set php /usr/bin/php8.5 && \
    php -r 'if (PHP_VERSION_ID < 80514 || PHP_VERSION_ID >= 80600) { exit(1); }'

COPY composer.json observer.php optimize.php starter.sh observer_runner.sh optimize_runner.sh /var/www/localhost/
COPY supervisord.conf /etc/supervisord.conf
COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer

RUN cd /var/www/localhost && composer update && \
chown -R manticore:manticore /var/log/manticore/ /var/lib/manticore/ /var/run/manticore /etc/manticoresearch/ /usr/share/manticore/ /var/log/supervisor /dev/stdout && \
chown -R www-data /var/www/localhost/ /etc/manticoresearch/manticore.conf /dev/stdout

WORKDIR /var/www/localhost/

CMD ["./starter.sh"]

