FROM php:8.2-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    nginx

# Clear cache
RUN apt-get clean && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy composer files first for better caching
COPY composer.json composer.lock /var/www/html/

# Install dependencies (without running post-install scripts first)
RUN composer install --optimize-autoloader --no-dev --no-scripts

# Copy existing application directory contents
COPY . /var/www/html

# Remove problematic service providers from config for production
RUN sed -i '/Laravel\\Pail\\PailServiceProvider/d' config/app.php || true
RUN sed -i '/Laravel\\Sail\\SailServiceProvider/d' config/app.php || true

# Generate optimized autoloader (without post-scripts)
RUN composer dump-autoload --optimize --no-scripts

# Clear any existing config cache
RUN php artisan config:clear || true

# Copy nginx configuration
COPY nginx.conf /etc/nginx/nginx.conf

# Change current user to www
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html/storage \
    && chmod -R 755 /var/www/html/bootstrap/cache

# Create a startup script
RUN echo '#!/bin/sh' > /start.sh && \
    echo 'php artisan config:cache || true' >> /start.sh && \
    echo 'php artisan route:cache || true' >> /start.sh && \
    echo 'php artisan view:cache || true' >> /start.sh && \
    echo 'php-fpm -D' >> /start.sh && \
    echo 'nginx -g "daemon off;"' >> /start.sh && \
    chmod +x /start.sh

# Expose port 8000 and start php-fpm server
EXPOSE 8000

CMD ["/start.sh"]
