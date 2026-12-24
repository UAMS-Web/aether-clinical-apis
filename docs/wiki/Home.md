Aether Clinical APIs serves a versioned, read-only registry of clinical API endpoints from a Statamic site: the provider data the UAMS Health app reads, and any endpoint a host or another add-on registers. It is for developers who add or maintain those endpoints, and for the app team that reads them.

The [README](https://github.com/UAMS-Web/aether-clinical-apis#readme) keeps an overview, the requirements and installation. This wiki holds the guide, the reference and troubleshooting.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-clinical-apis#installation): add the package to a Statamic install.

## Guides

- [Register an endpoint](Register-an-endpoint.md): serve a new endpoint from a host service provider, cache it, pin its payload with a contract test, and version a change.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Reference](Reference.md): the configuration, every argument of an endpoint definition, responses, caching, contract tests and the commands.
- [Provider endpoints](Provider-endpoints.md): the Find a Doc provider endpoints, their settings and every field they return.
- [WordPress provider endpoints](WordPress-provider-endpoints.md): the temporary WordPress-shaped copy the app reads until it moves to `v1`, and where each WordPress key comes from.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
