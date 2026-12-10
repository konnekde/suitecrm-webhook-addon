# Runs composer and PHPUnit for the integration tests. The tests start their containers through the docker CLI
# (testcontainers-php shells out to it), and composer:2 has none.
FROM composer:2
RUN apk add --no-cache docker-cli
ENTRYPOINT []
