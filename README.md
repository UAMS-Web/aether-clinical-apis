# Aether Clinical APIs

A Statamic add-on that serves a versioned, read-only registry of clinical API endpoints. The first endpoint set is the provider data the UAMS Health app reads. It is part of the Aether family of UAMS Statamic add-ons, under the `UAMSWeb\Aether\ClinicalApis` namespace.

The add-on is in development and has no release yet: it registers its service provider and configuration and serves no endpoint so far.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-clinical-apis
```

Laravel discovers the service provider through `extra.laravel.providers`. To change the add-on's settings, publish its configuration file to the host as `config/clinical_apis.php`:

```bash
php artisan vendor:publish --tag=aether-clinical-apis-config
```

## Development

Developing against a host application, and the host-bound tests, are covered in [the development guide](docs/DEVELOPMENT.md). The Packagist and Marketplace steps are in [the submission checklist](docs/SUBMISSION.md). The repository started from [`UAMS-Web/statamic-addon-template`](https://github.com/UAMS-Web/statamic-addon-template); `AGENTS.md` lists the commands and the gate.

## License

No license yet. The choice waits on the general decision from UAMS legal in [`UAMS-Web/uams-statamic#261`](https://github.com/UAMS-Web/uams-statamic/issues/261).
