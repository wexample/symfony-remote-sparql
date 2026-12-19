## Architecture

Under `Wexample\SymfonyRemoteSparql\` (PSR-4 on `src/`):

- src/Service/SparqlClient.php, one endpoint: `select()` over HTTP GET with `Accept: application/sparql-results+json`, the configured `User-Agent`, tried again as its `options` say. Transport errors, error statuses and an answer without `results.bindings` (or `boolean`) count as failures; the last one is raised as php-remote's `RemoteException`, with the remote's key. It extends symfony-remote's `AbstractHttpRemote`, a `RemoteInterface`, so the autoconfiguration registers it.
- src/Helper/SparqlValueHelper.php, static readings of row values.
- src/DependencyInjection/WexampleSymfonyRemoteSparqlExtension.php defines a client per entry of `endpoints` (src/DependencyInjection/Configuration.php, Wikidata by default), autoconfigured, with a named autowiring alias, and aliases the class to the first one.

### Tests

Unit tests on Symfony's `MockHttpClient`, with no delay between attempts: rows and prefixes, a retry, the final `RemoteException`, an answer of another format, the status, the norm every remote holds to (`RemoteTestCaseTrait`) and a client per endpoint built by the extension.
