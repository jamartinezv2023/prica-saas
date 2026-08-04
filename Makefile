.PHONY: install up down test quality migrate

install:
	composer install

up:
	docker compose up -d --build

down:
	docker compose down

test:
	composer test

quality:
	composer quality

migrate:
	php bin/console doctrine:migrations:migrate --no-interaction
