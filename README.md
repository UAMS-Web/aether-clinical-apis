# Aether Clinical APIs

A Statamic add-on that serves a versioned, read-only registry of clinical API endpoints for apps UAMS does not update with its website, starting with the provider data the UAMS Health app reads. It is part of the Aether family of UAMS Statamic add-ons, under the `UAMSWeb\Aether\ClinicalApis` namespace.

An endpoint is a registration and a handler: the add-on routes it under a version, answers it in one JSON envelope, caches and throttles it, clears its cache when the entries it reads change, and marks it deprecated. A host or another add-on registers its own endpoints the same way. The add-on is in development and has no release yet.

## Endpoints

| Method and path | Answers |
| --- | --- |
| `GET /api/v1/find-a-doc/providers` | Every provider eligible for a clinical profile and searchable. |
| `GET /api/v1/find-a-doc/providers/{provider}` | One such provider by entry id. |
| `GET /wp-json/wp/v2/provider` | Temporary: the same providers as WordPress post objects, for the app until it reads `v1`. |
| `GET /wp-json/wp/v2/provider/{id}` | Temporary: one such provider by its WordPress post id. |

While `uams-web/aether-clinical` still serves these two paths itself, the add-on leaves them to it. The fields they return are listed on the wiki's [Provider endpoints](https://github.com/UAMS-Web/aether-clinical-apis/wiki/Provider-endpoints) page. The temporary WordPress-shaped paths answer with no envelope, in the shape the UAMSWP-Find-a-Doc plugin gave, and are described on the [WordPress provider endpoints](https://github.com/UAMS-Web/aether-clinical-apis/wiki/WordPress-provider-endpoints) page.

Eligibility and searchability are decided by `uams-web/aether-clinical` and `uams-web/aether-people`. Endpoints call their services and never re-implement those rules, so the site and the app agree about who is shown.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-clinical-apis
```

Laravel discovers the service provider through `extra.laravel.providers`.

## Configuration

The add-on's defaults live in `config/clinical_apis.php`: the URL prefix every endpoint is served under (`api`), and, for an endpoint with no value of its own, the requests a client may make each minute (60) and the cache time (300 seconds). Publish a copy to the host to change them:

```bash
php artisan vendor:publish --tag=aether-clinical-apis-config
```

The provider endpoints read their own `config/find_a_doc_api.php`. Every key and environment variable is in the wiki's [Reference](https://github.com/UAMS-Web/aether-clinical-apis/wiki/Reference).

## Adding an endpoint

[Register an endpoint](https://github.com/UAMS-Web/aether-clinical-apis/wiki/Register-an-endpoint) walks through registering one from a host service provider, with caching, a contract test and the rules for when a change needs a new version. `php artisan clinical-apis:list` shows every registered endpoint.

## Development

Developing against a host application, and the host-bound tests, are covered in [the development guide](docs/DEVELOPMENT.md). The Packagist and Marketplace steps are in [the submission checklist](docs/SUBMISSION.md). The repository started from [`UAMS-Web/statamic-addon-template`](https://github.com/UAMS-Web/statamic-addon-template); `AGENTS.md` lists the commands and the gate.

## License

MIT. See [`LICENSE`](LICENSE).
