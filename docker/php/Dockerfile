# Base stage: shared PHP image and extensions
FROM serversideup/php:8.5-fpm-nginx-alpine AS base

# Same as the base image default; declared so relative COPY paths are explicit.
WORKDIR /var/www/html

USER root

# Configure PHP uploads
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/

USER www-data

# Development target: with dev dependencies, ready for volume mounts
FROM base AS development

USER root

# Save the build arguments as a variable
ARG USER_ID
ARG GROUP_ID

# Use the build arguments to change the UID 
# and GID of www-data while also changing 
# the file permissions for NGINX
RUN docker-php-serversideup-set-id www-data $USER_ID:$GROUP_ID && \
    \
    # Update the file permissions to match the new UID/GID
    docker-php-serversideup-set-file-permissions --owner $USER_ID:$GROUP_ID

# Serversideup/php Laravel automations
ENV PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=1 \
    PHP_OPCACHE_REVALIDATE_FREQ=0 \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=false \
    AUTORUN_DEBUG=true

# Run entrypoint-dev.sh to install dependencies and run migrations
COPY --chmod=755 docker/php/entrypoint-dev.sh /etc/entrypoint.d/entrypoint-dev.sh

# Run as www-data (with host UID/GID) so volume files have correct ownership
USER www-data

EXPOSE 8080

# Production target: optimized, no dev dependencies
FROM base AS production

USER root

# Copy composer files first for better caching
COPY --chown=www-data:www-data composer.json composer.lock ./

# Install dependencies without dev packages
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Copy application code
COPY --chown=www-data:www-data . .

# Generate optimized autoloader
RUN composer dump-autoload --optimize --no-dev

# Set permissions for Laravel directories
RUN chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Switch back to www-data user for security
USER www-data

EXPOSE 8080
