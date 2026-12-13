# Enterprise integrations

RunDef models integrations as executable knowledge. The **Integrations** screen lets you define inbound endpoints, outbound connectors, authentication, contracts, and transformations, and operate secrets, identities, and queues without embedding credentials in definitions.

## Inbound flow

1. Create a consumer identity and the required secrets.
2. Create an `AUTH_PROFILE` and a JSON Schema or XSD `CONTRACT`.
3. Create a `TRANSFORMATION` if the external contract differs from the internal model.
4. Create an `API_ENDPOINT` with its route, method, formats, profile, contract, and dispatch to a `PROCESS` or `EVENT`.
5. Publish the definition. Its URL is under `/api/external/{route}`.

The gateway applies format handling, authentication, HMAC replay protection, rate limiting, contract validation, transformation, idempotency, and correlation before dispatching the request. `ASYNC` endpoints enqueue messages and return HTTP 202.

## Outbound flow

A `CONNECTOR` defines the protocol, destination, profile, and operations. A process calls it with the `INVOKE_CONNECTOR` step. Supported protocols and formats include REST/HTTP, JSON, XML, SOAP, FORM, FTP/FTPS, and SFTP/SCP, synchronously or through the queue.

Authentication profiles support API Key, Bearer, Basic, Digest, OAuth2 Client Credentials, JWT HS256/RS256, HMAC, mTLS, WS-Security UsernameToken/X509, username and password over TLS, and SSH keys.

## Operations

The operations center shows `PENDING`, `PROCESSING`, `COMPLETED`, `RETRY`, and `DEAD` states, attempt counts, correlation, and reprocessing controls. Run the worker with:

```bash
php8.2 scripts/integration_worker.php
php8.2 scripts/integration_worker.php --once --limit=50
```

Select an application by code with `--application=demo` (replace `demo` as needed). For applications using releases, each message retains its receiving release even if another version is activated before processing.

For production, run it continuously with systemd, Supervisor, or the orchestrator used by the deployment.

## Specifications

- `GET /api/integrations/openapi` generates OpenAPI 3.0 from published endpoints.
- `GET /api/integrations/wsdl/{namespace.code}` generates WSDL for a published SOAP endpoint.

Both administration routes require a session. External business calls do not use a session or CSRF and apply the authentication configured for each endpoint.

## Security configuration

Set a stable, dedicated `RUNDEF_MASTER_KEY` before using a production environment. Secrets and OAuth tokens are encrypted at rest. Store certificates, private keys, and passwords in the vault and reference them as `secret:code`.
