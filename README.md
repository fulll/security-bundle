SecurityBundle
==============

[![Build Status](https://travis-ci.com/fulll/security-bundle.svg?branch=master)](https://travis-ci.com/fulll/security-bundle)

This bundle is a fork of [rezzza/SecurityBundle](https://github.com/rezzza/SecurityBundle).

:warning: **The last version is only available from Symfony 5.**

If you are using an older version, the default branch is the [v5 branch](https://github.com/fulll/security-bundle/tree/v5) for backward compatibility.

Symfony Security has introduced a new security system in Symfony 5.3.
In Symfony 6 the legacy system is removed in favor of this system.

The new authenticator system is not compatible with older versions of Symfony.
When enabled, all security systems of your project must use the new authenticator system.

# Installation

## With Composer

```json
    "require": {
        "fulll/security-bundle": "~6.0",
    }
```

## Enable Bundle

In `config/bundles.php`:

```php
Rezzza\SecurityBundle\RezzzaSecurityBundle::class => ['all' => true],
```

# Request signature checker

Validate a signature sent by client in query string, this signature can have a lifetime.

Criterias are:

- Time send on signature (if replay_protection activated)
- RequestMethod
- http host
- path info
- content - RAW_DATA (posted fields)

It'll hash all theses criterias with a secret defined on `security.yml`, example:

```yaml
# security.yml
security:
    # only for sf5
    enable_authenticator_manager: true

    providers:
      # In this new version a provider must be defined to use a custom authenticator.
      request_signature:
        id: fulll.request_signature.provider

    firewalls:
        api:
            pattern: ^/api/.*
            # must be declared explicitly if there are several providers
            provider: request_signature
            request_signature:
                algorithm: SHA1
                # you can easily ignore this when use functional tests by example
                ignore:    %request_signature.ignore%
                # secret of symfony application or an other one
                secret:    %secret%
                # https://.............?_signature=....
                parameter: _signature
                # Do you want to add a lifetime criteria ? By this way the signature will be transitory
                replay_protection:
                    enabled:   true
                    lifetime:  600
                    parameter: _signature_ttl
                # optional: bind extra badges to the passport/token
                badges:
                    # currently the only available badge
                    accounting_firm_id:
                        # where to look for the value: header|query|request|attribute
                        source: header
                        # key/name used to fetch the value
                        name: X-Accounting-Firm-Id
                    # shortcut for accounting_firm_id: { source: header, name: X-Accounting-Firm-Id }
                    # accounting_firm_id: ~

```

When `badges.accounting_firm_id` is configured, the value is read from the request (per
`source`/`name`) and exposed as an `AccountingFirmIdBadge` on the `Passport`, then injected as
`accountingFirmId` (int) into `SignatureValidToken`. If the value is missing or not numeric,
the request is rejected (401).

Build the signature:

```php
$signatureConfig = new SignatureConfig(true, 'sha1', 's3cr3t');
$signedRequest = new SignedRequest(
    'GET',
    'subdomain.domain.tld',
    '/path/to/resources',
    'content',
    $signatureTime // if needed
);

$signature = $signedRequest->buildSignature($signatureConfig);
```

You can define distant firewall on a config:

```yml
rezzza_security:
    firewalls:
        my_firewall:
            # algorithm:        'SHA1' default
            secret:            'IseeDeadPeopleEverywhere'
            # replay_protection: true # default
            # ttl: 0 # Default
```

And then:

```php
$signatureConfig = $this->container->get('rezzza.security.signature_config.my_firewall');

$signedRequest = new SignedRequest(
    'GET',
    'subdomain.domain.tld',
    '/path/to/resources',
    'content',
    $signatureTime // if needed
);

$signature = $signedRequest->buildSignature($signatureConfig);
```

Do you use PSR7 request ?

```php
$signatureConfig = $this->container->get('rezzza.security.signature_config.my_firewall');

$url     = 'http://domain.tld/api/uri.json?foo= bar';
// example with guzzle psr7 implementation.
$request = new \GuzzleHttp\Psr7\Request('GET', $url);

$signer  = new \Rezzza\SecurityBundle\Request\Psr7RequestSigner($signatureConfig);
$request = $signer->sign($request);

$response = (new \GuzzleHttp\Client())->send($request);
```

# Obfuscate request

If you have critical data coming on your application, you may not want to expose them into symfony profiler. You can easily define which data will not appear on this one on each routes.

```
rezzza_security:
    request_obfuscator:
        enabled: 1
```

In your controller:

```php
use Rezzza\SecurityBundle\Controller\Annotations\ObfuscateRequest;

#[ObfuscateRequest([
    'content' => '*',                              // $request->getContent()
    'request_headers' => ['x-api-key'],            // $request->headers->get('x-api-key')
    'request_request' => ['customer[password]'],   // $request->request->all()['customer']['password']
])]
public function indexAction(Request $request)
{
}
```

Only the listed keys are obfuscated in the Symfony profiler; `#[ObfuscateRequest]` without patterns obfuscates nothing.
The raw body (`content`) is collected separately from `request_request`, so list both to hide posted fields.

## Upgrading from the `@ObfuscateRequest` annotation

The bundle no longer requires `doctrine/common`. Replace docblock annotations with the attribute:

```diff
-/**
- * @ObfuscateRequest(content="*", request_request={"customer[password]"})
- */
+#[ObfuscateRequest(['content' => '*', 'request_request' => ['customer[password]']])]
```

Docblock annotations are deprecated. They are only read if your application already provides an `annotation_reader`
service (`doctrine/annotations` with `framework.annotations` enabled, Symfony < 7). Without it, profiling an action
that uses `@ObfuscateRequest` throws a `LogicException`, to avoid silently exposing sensitive data. An annotation imported
under another name (`use ... as Foo`) is not detected and is ignored.

Keys to obfuscate are:

- format
- content
- content_type
- status_text
- status_code
- request_query ($_GET)
- request_request ($_POST)
- request_headers ($_HEADER)
- request_server ($_SERVER)
- request_cookies ($_COOKIES)
- request_attributes ($request->attributes)
- response_headers
- session_metadata
- session_attributes
- flashes
- path_info
- controller
- locale

# WishList

- QueryString or HTTP Headers
- Unit Tests with atoum
