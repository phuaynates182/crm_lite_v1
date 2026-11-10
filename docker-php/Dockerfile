FROM php:8.2-apache

# Extensiones PHP para MySQL (PDO)
RUN docker-php-ext-install pdo pdo_mysql

# Límites de subida de archivos (facturas, cotizaciones de proveedor, logos)
RUN { \
        echo "upload_max_filesize=10M"; \
        echo "post_max_size=12M"; \
    } > /usr/local/etc/php/conf.d/crm-uploads.ini

# Copiar TODO el proyecto (config queda fuera del docroot por seguridad)
COPY php-crm/ /var/www/crm/

# DocumentRoot apuntado a public/
ENV APACHE_DOCUMENT_ROOT=/var/www/crm/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf && \
    sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

RUN chown -R www-data:www-data /var/www/crm

EXPOSE 80
CMD ["apache2-foreground"]
