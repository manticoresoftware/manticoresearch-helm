FROM manticoresearch/manticore:32.1.3

RUN apt-get --fix-broken install -y && echo 'debconf debconf/frontend select Noninteractive' | debconf-set-selections && \
    apt-get update && apt-get install -y ca-certificates curl && \
    curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb && \
    dpkg -i /tmp/debsuryorg-archive-keyring.deb && \
    printf 'Types: deb\nURIs: https://packages.sury.org/php/\nSuites: noble\nComponents: main\nSigned-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg\n' > /etc/apt/sources.list.d/php.sources && \
    apt-get update && apt-get install -y php8.5-cli php8.5-mysql php8.5-curl php8.5-zip php8.5-xml php8.5-mbstring wget git \
    supervisor dnsutils && rm -f /tmp/debsuryorg-archive-keyring.deb && rm -rf /var/lib/apt/lists/*

RUN update-alternatives --set php /usr/bin/php8.5 && \
    php -r 'if (PHP_VERSION_ID < 80514 || PHP_VERSION_ID >= 80600) { exit(1); }'

COPY composer.json manticore.conf shutdown.sh starter.sh replica.php env_reader.php /etc/manticoresearch/
COPY supervisord.conf /etc/supervisord.conf
COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer

RUN chown -R manticore:manticore /var/log/manticore/ /var/lib/manticore/ /var/run/manticore /etc/manticoresearch/ /usr/share/manticore/ /dev/stdout

RUN cd /etc/manticoresearch/ && composer update

WORKDIR /etc/manticoresearch/

CMD ["./starter.sh"]
