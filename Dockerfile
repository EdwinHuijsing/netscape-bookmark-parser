FROM php:8.3.30-cli-alpine

RUN apk add --no-cache git zip

WORKDIR /var/www/
