FROM php:8.3-cli
WORKDIR /app
COPY . .
RUN mkdir -p storage
EXPOSE 8010
CMD ["php", "-S", "0.0.0.0:8010", "-t", "public", "public/index.php"]
