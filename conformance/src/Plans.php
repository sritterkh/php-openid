<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

/**
 * The relying party test plans of the suite that the library is tested against, and the results expected
 * where a module does not end with PASSED. Every deviation from these expectations fails the run.
 */
final class Plans
{
    /**
     * @return array<string, array{plan: string, variant: array<string, string>, client?: array<string, string|bool>, registration?: array<string, array<string, mixed>>, request_objects?: bool, fapi?: bool, expected: array<string, array{string, string}>}>
     */
    public static function all(): array
    {
        $static = ['client_registration' => 'static_client'];
        $basic = [...$static, 'request_type' => 'plain_http_request'];
        $withAuth = [...$basic, 'client_auth_type' => 'client_secret_basic', 'response_mode' => 'default'];
        $unsignedIdToken = [
            'SKIPPED',
            'Unsigned ID tokens are always rejected (secure default); the suite accepts a rejection by skipping the module.',
        ];

        return [
            'basic' => [
                'plan' => 'oidcc-client-basic-certification-test-plan',
                'variant' => $basic,
                'expected' => [
                    'oidcc-client-test-idtoken-sig-none' => $unsignedIdToken,
                ],
            ],
            'form-post-basic' => [
                'plan' => 'oidcc-client-formpost-basic-certification-test-plan',
                'variant' => $basic,
                'expected' => [
                    'oidcc-client-test-idtoken-sig-none' => $unsignedIdToken,
                ],
            ],
            'config' => [
                'plan' => 'oidcc-client-config-certification-test-plan',
                'variant' => $withAuth,
                'expected' => [
                    'oidcc-client-test-idtoken-sig-none' => $unsignedIdToken,
                ],
            ],
            'refresh-token' => [
                'plan' => 'oidcc-client-refreshtoken-test-plan',
                'variant' => [...$withAuth, 'response_type' => 'code'],
                'expected' => [],
            ],
            'dynamic' => [
                // The comprehensive plan with dynamic registration, as the suite's own CI runs it against its reference
                // client. The "Dynamic OP" certification plan itself requires request objects by reference throughout.
                'plan' => 'oidcc-client-test-plan',
                'variant' => [
                    'client_registration' => 'dynamic_client',
                    'request_type' => 'plain_http_request',
                    'client_auth_type' => 'client_secret_basic',
                    'response_type' => 'code',
                    'response_mode' => 'default',
                ],
                'registration' => [
                    'oidcc-client-test-userinfo-signed' => ['userinfo_signed_response_alg' => 'RS256'],
                ],
                'expected' => [
                    'oidcc-client-test-idtoken-sig-none' => $unsignedIdToken,
                    'oidcc-client-test-userinfo-bearer-body' => [
                        'INTERRUPTED',
                        'Access tokens are only sent in the Authorization header (RFC 6750, section 2.1); the optional form body method is not offered.',
                    ],
                ],
            ],
            'dynamic-certification' => [
                // Every module registers a client and passes the request by reference ("request_uri", RFC 9101).
                'plan' => 'oidcc-client-dynamic-certification-test-plan',
                'variant' => ['client_auth_type' => 'client_secret_basic', 'response_mode' => 'default'],
                'request_objects' => true,
                'registration' => [
                    'oidcc-client-test-userinfo-signed' => ['userinfo_signed_response_alg' => 'RS256'],
                ],
                'expected' => [
                    'oidcc-client-test-idtoken-sig-none' => $unsignedIdToken,
                ],
            ],
            'fapi2' => [
                // FAPI 2.0 Security Profile: private_key_jwt, PAR, DPoP-bound tokens and a protected resource.
                'plan' => 'fapi2-security-profile-final-client-test-plan',
                'variant' => [
                    'fapi_profile' => 'plain_fapi',
                    'authorization_request_type' => 'simple',
                    'client_auth_type' => 'private_key_jwt',
                    'fapi_client_type' => 'oidc',
                    'grant_management' => 'disabled',
                    'sender_constrain' => 'dpop',
                ],
                'fapi' => true,
                'expected' => [],
            ],
            'third-party-initiated-login' => [
                'plan' => 'oidcc-client-test-3rd-party-init-login-test-plan',
                'variant' => [...$withAuth, 'response_type' => 'code'],
                'client' => ['initiate_login_uri' => RelyingParties::INITIATE_LOGIN_URI],
                'expected' => [],
            ],
            'rp-initiated-logout' => [
                'plan' => 'oidcc-client-rp-initiated-logout-rp-basic',
                'variant' => $withAuth,
                'client' => ['backchannel_logout_uri' => RelyingParties::BACKCHANNEL_LOGOUT_URI],
                'expected' => [],
            ],
            'back-channel-logout' => [
                'plan' => 'oidcc-client-back-channel-logout-rp-basic',
                'variant' => $withAuth,
                'client' => ['backchannel_logout_uri' => RelyingParties::BACKCHANNEL_LOGOUT_URI],
                'expected' => [],
            ],
            'front-channel-logout' => [
                'plan' => 'oidcc-client-front-channel-logout-rp-basic',
                'variant' => $withAuth,
                'client' => ['frontchannel_logout_uri' => RelyingParties::FRONTCHANNEL_LOGOUT_URI, 'frontchannel_logout_session_required' => true],
                'expected' => [
                    'oidcc-client-test-rp-frontchannel-rpinitlogout' => [
                        'REVIEW',
                        'The suite cannot see the logout in the iframe and always asks for a screenshot.',
                    ],
                ],
            ],
        ];
    }
}
