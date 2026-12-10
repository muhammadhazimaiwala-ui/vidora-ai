FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev ffmpeg \
 && docker-php-ext-install pdo_pgsql pdo_mysql \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
 && printf 'PassEnv DATABASE_URL FAL_KEY FAL_MOCK CF_ACCOUNT_ID CF_API_TOKEN ADMIN_EMAILS APP_NAME APP_URL APP_TIMEZONE APP_DEBUG DAILY_FREE_CREDITS SAVE_MEDIA DB_DSN DB_USER DB_PASS DB_SSLMODE\n' > /etc/apache2/conf-enabled/vidora-env.conf
COPY . /var/www/html
# Allow finished videos (up to 20 MB) to be posted from the browser.
RUN printf 'post_max_size=32M\nupload_max_filesize=32M\nmemory_limit=256M\n' > /usr/local/etc/php/conf.d/vidora.ini
# The top-level .htaccess is only for shared hosting; here the web root is already public/, so it would break routing.
RUN rm -f /var/www/html/.htaccess && mkdir -p /var/www/html/storage /var/www/html/public/media && chown -R www-data:www-data /var/www/html/storage /var/www/html/public/media
EXPOSE 10000
CMD ["sh", "-c", "sed -i \"s/^Listen .*/Listen ${PORT:-10000}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:[0-9]*>/<VirtualHost *:${PORT:-10000}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
