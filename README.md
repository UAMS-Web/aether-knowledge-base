# Aether Knowledge Base

A Statamic add-on that holds knowledge bases and knowledge base tags for UAMS Statamic sites. It is one of the Aether add-ons: each owns one area of content, so that the sites which need it share one implementation.

The add-on is at its starting point. It carries the package skeleton and its checks, and no knowledge base code yet.

## Requirements

- PHP 8.4 or later
- Statamic 6.35 or later

## Installation

```bash
composer require uams-web/aether-knowledge-base
```

The package is listed under `extra.laravel.providers` in `composer.json`, so a host application discovers its service provider (`UAMSWebAetherKnowledgeBase\ServiceProvider`) with no further step.

To change the add-on's settings, publish its configuration file to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-knowledge-base-config
```

## License

MIT. See [`LICENSE`](LICENSE).

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). The reasons behind the repository's decisions are in [the decision log](docs/DECISIONS.md).
