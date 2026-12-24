FROM php:8.2-fpm-alpine

# Install system dependencies and PHP extensions
RUN apk add --no-cache \
    curl \
    git \
    vim \
    # PHP extensions
    && docker-php-ext-install pdo pdo_mysql \
    && pecl install redis \
    && docker-php-ext-enable redis

# Set working directory
WORKDIR /var/www/html

# Copy composer and install vendor
COPY composer.json composer.lock ./
RUN if [ ! -d vendor ]; then \
        composer install --no-dev --optimize-autoloader --no-interaction; \
    fi

# Copy application source
COPY . .

# Verify vendor exists
RUN if [ ! -d vendor ]; then \
        echo "ERROR: vendor directory not found!"; \
        exit 1; \
    fi

EXPOSE 9000
CMD ["php-fpm"]