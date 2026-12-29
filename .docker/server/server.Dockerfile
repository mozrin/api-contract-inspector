FROM node:24 AS assets
WORKDIR /app
COPY package*.json tsconfig.json vite.config.ts ./
COPY resources resources
COPY assets assets
COPY tests/browser tests/browser
RUN npm ci --ignore-scripts --no-audit --no-fund && npm run build

FROM composer:2.11.3
WORKDIR /app
COPY . .
COPY --from=assets /app/public/build public/build
RUN mkdir -p storage/framework/views storage/framework/sessions storage/framework/cache/data storage/logs bootstrap/cache \
    && composer install --no-interaction --prefer-dist --no-progress \
    && composer install -d engine --no-interaction --prefer-dist --no-progress
CMD ["php", "artisan", "serve", "--host=127.0.0.1", "--port=8000", "--no-reload"]
