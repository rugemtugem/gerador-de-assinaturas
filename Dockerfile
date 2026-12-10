# Contêiner para o Dokploy: PHP com Apache, para o .htaccess valer como na hospedagem comum.
FROM php:8.3-apache

# reescrita (HTTPS), cabeçalhos, cache e compressão que o .htaccess usa
RUN a2enmod rewrite headers expires deflate \
 && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
 && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/zz-esconder-versao.conf \
 && printf 'upload_max_filesize=5M\npost_max_size=8M\nmax_file_uploads=20\nmax_execution_time=30\nexpose_php=Off\n' > /usr/local/etc/php/conf.d/assinatura.ini

COPY --chown=www-data:www-data . /var/www/html/
# no repositório o arquivo se chama "htaccess" (sem ponto) para não esconder no Finder; no servidor ele vira o .htaccess
RUN mv /var/www/html/htaccess /var/www/html/.htaccess \
 && rm -f /var/www/html/Dockerfile /var/www/html/README.md \
 && mkdir -p /var/www/html/uploads /var/www/html/admin/data \
 && chown -R www-data:www-data /var/www/html/uploads /var/www/html/admin/data

# fotos, logos e os dados do painel ficam fora do contêiner: um deploy novo não apaga nada
VOLUME ["/var/www/html/uploads", "/var/www/html/admin/data"]
EXPOSE 80
