ARG USER_ID=1000
ARG GROUP_ID=1000

# base: os, user, php, composer
FROM rockylinux/rockylinux:10.0 AS base

SHELL ["/bin/bash", "-c"]

# the default of 3 parallel downloads lets a single slow file stall dnf
RUN echo 'max_parallel_downloads=10' >> /etc/dnf/dnf.conf

RUN dnf upgrade -y --refresh

RUN dnf install -y epel-release https://rpms.remirepo.net/enterprise/remi-release-10.rpm

RUN dnf install -y --nobest \
    git \
    glibc-langpack-de \
    langpacks-de \
    nmap-ncat \
    php85-php-ast \
    php85-php-bcmath \
    php85-php-cli \
    php85-php-fpm \
    php85-php-intl \
    php85-php-mbstring \
    php85-php-opcache \
    php85-php-pecl-apcu \
    php85-php-pecl-mongodb2 \
    php85-php-pecl-zip \
    php85-php-sodium \
    php85-php-xml \
    procps-ng \
    unzip

RUN ln -sf /usr/bin/php85 /usr/bin/php

ENV TZ=Europe/Zurich

RUN echo "LANG=de_CH.UTF-8" > /etc/locale.conf \
    && cp -f /usr/share/zoneinfo/${TZ} /etc/localtime

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/bin --filename=composer

COPY docker/php/files/base /

ARG USER_ID
ARG GROUP_ID

RUN mkdir -p /home/php \
    && (getent group ${GROUP_ID} >/dev/null || groupadd -g ${GROUP_ID} php) \
    && useradd -u ${USER_ID} -g ${GROUP_ID} -s /bin/bash -M php \
    && chown -Rf php: /home/php

USER php

WORKDIR /home/php

# dev: development tooling, node and coding agents, source gets mounted to /app
FROM base AS dev

USER root

RUN dnf install -y --nobest \
    libatomic \
    php85-php-devel \
    php85-php-pecl-pcov \
    php85-php-pecl-xdebug3 \
    sudo \
    supervisor \
    vim \
    zsh

# php85-php-devel requires php-nikic-php-parser5 (epel), which pulls in the distro php8.4-cli and with it a
# /usr/bin/php that replaces the php85 symlink of the base stage
RUN ln -sf /usr/bin/php85 /usr/bin/php

RUN rm /etc/opt/remi/php85/php.d/15-xdebug.ini \
    && rm /etc/opt/remi/php85/php.d/40-pcov.ini

COPY docker/php/files/dev /

RUN chown -Rf php: /home/php \
    && echo 'php ALL=(ALL) NOPASSWD: ALL' > '/etc/sudoers.d/php'

USER php

RUN curl -fsSL https://fnm.vercel.app/install | bash -s -- --install-dir "$HOME/.fnm" --skip-shell \
    && source ~/.bashrc \
    && fnm install 26 \
    && fnm default 26 \
    && fnm use 26 \
    && npm install -g npm@latest \
    && npm install -g corepack@latest

RUN source ~/.bashrc \
    && set -o pipefail \
    && curl -fsSL https://antigravity.google/cli/install.sh | bash \
    && mkdir -p "$HOME/.gemini" \
    && mkdir -p "$HOME/.config/antigravity"

# npm runs install scripts only of allowed packages: the harnesses need theirs (native binaries, prebuilt modules),
# also when they update themselves (a plain `npm install -g`), so the permission goes into npm's global config of the
# image (not ~/.npmrc, that one is mounted from the host); allow-scripts is a single list, so each harness appends to it

# claude code puts its native binary in place by its postinstall
RUN source ~/.bashrc \
    && allowed="$(npm config get allow-scripts --location=global)" \
    && npm config set allow-scripts "${allowed:+$allowed,}@anthropic-ai/claude-code" --location=global \
    && npm install -g @anthropic-ai/claude-code \
    && mkdir -p "$HOME/.claude"

RUN source ~/.bashrc \
    && npm install -g @openai/codex \
    && mkdir -p "$HOME/.codex"

RUN source ~/.bashrc \
    && allowed="$(npm config get allow-scripts --location=global)" \
    && npm config set allow-scripts "${allowed:+$allowed,}@github/keytar,node-pty" --location=global \
    && npm install -g @google/gemini-cli \
    && mkdir -p "$HOME/.gemini"

RUN source ~/.bashrc \
    && allowed="$(npm config get allow-scripts --location=global)" \
    && npm config set allow-scripts "${allowed:+$allowed,}opencode-ai" --location=global \
    && npm install -g opencode-ai@latest \
    && mkdir -p "$HOME/.config/opencode" \
    && mkdir -p "$HOME/.local/share/opencode"

RUN source ~/.bashrc \
    && allowed="$(npm config get allow-scripts --location=global)" \
    && npm config set allow-scripts "${allowed:+$allowed,}@google/genai,protobufjs" --location=global \
    && npm install -g @earendil-works/pi-coding-agent \
    && mkdir -p "$HOME/.pi/agent" \
    && pi install git:github.com/huggingface/pi-llama

WORKDIR /app

CMD /usr/bin/supervisord

# prod: application with production dependencies only (default target)
FROM base AS prod

ARG USER_ID
ARG GROUP_ID

COPY --chown=${USER_ID}:${GROUP_ID} bin /app/bin
COPY --chown=${USER_ID}:${GROUP_ID} config /app/config
COPY --chown=${USER_ID}:${GROUP_ID} public /app/public
COPY --chown=${USER_ID}:${GROUP_ID} src /app/src
COPY --chown=${USER_ID}:${GROUP_ID} composer.json openapi.yml /app/

WORKDIR /app

RUN composer install --no-dev --optimize-autoloader

CMD /opt/remi/php85/root/usr/sbin/php-fpm -F -y /etc/opt/remi/php85/php-fpm.conf
