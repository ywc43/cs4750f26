FROM php:8.3-apache

# Install MySQL PDO driver used by website/db.php
RUN docker-php-ext-install pdo pdo_mysql

# Cloud Run sends traffic to port 8080 instead of Apache's default port 80
RUN sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
 && sed -i 's/:80/:8080/' /etc/apache2/sites-available/000-default.conf

# Publish only the website/ folder
COPY website/ /var/www/html/

EXPOSE 8080