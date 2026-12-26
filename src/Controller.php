<?php

namespace ScummVM\Cloud;

use Random\Randomizer;
use Random\Engine\Secure as SecureRandom;
use Predis\Client as Predis;
use Psr\Container\ContainerInterface as Container;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Interfaces\RouteParserInterface as RouteParser;
use League\OAuth2\Client\Provider\AbstractProvider as OAuth2Provider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\Google as GoogleProvider;
use Stevenmaguire\OAuth2\Client\Provider\Dropbox as DropboxProvider;
use Stevenmaguire\OAuth2\Client\Provider\Box as BoxProvider;
use Stevenmaguire\OAuth2\Client\Provider\Microsoft as MicrosoftProvider;

class Controller
{
    public function __construct(protected Container $container, protected RouteParser $routeParser)
    {
    }

    /**
     * @param array<string, string> $args
     */
    public function index(Request $request, Response $response, array $args): Response
    {
        $renderer = $this->container->get('renderer');
        // Render index view
        return $renderer->render($response, 'index.phtml', $args);
    }

    /**
     * @param array<string, string> $args
     */
    public function token(Request $request, Response $response, array $args): Response
    {
        $cloud = $args['cloud'];

        $provider = $this->getCloudProvider($request, $cloud);
        if (!isset($provider)) {
            return self::withJson($response, ['error' => true, 'message' => 'Unknown cloud provider']);
        }

        if (!isset($request->getQueryParams()['code'])) {
            // If we don't have an authorization code then get one
            $authUrl = $provider['provider']->getAuthorizationUrl($provider['tokenParams']);
            $_SESSION['oauth2state'] = $provider['provider']->getState();
            $_SESSION['newFlow'] = "270";

            return $response
                ->withHeader('Location', $authUrl)
                ->withStatus(302);

            // Check given state against previously stored one to mitigate CSRF attack
        } elseif (
            empty($request->getQueryParams()['state']) || empty($_SESSION['oauth2state']) ||
                       ($request->getQueryParams()['state'] !== $_SESSION['oauth2state'])
        ) {
            if (isset($_SESSION['oauth2state'])) {
                unset($_SESSION['oauth2state']);
            }
            return self::withJson($response, ['error' => true, 'message' => 'Invalid state']);
        } else {
            $flow = "";
            if (!empty($_SESSION['newFlow'])) {
                $flow = $_SESSION['newFlow'];
            }

            if ($flow === "271") {
                try {
                    // Try to get an access token (using the authorization code grant)
                    $token = $provider['provider']->getAccessToken('authorization_code', [
                        'code' => $request->getQueryParams()['code']
                    ]);

                    $response_json = ['error' => false, 'storage' => $cloud, 'oauth' => $token];
                    $renderer = $this->container->get('renderer');
                    return $renderer->render($response, 'connect.phtml', [
                        'response_base64' => base64_encode(json_encode($response_json, JSON_THROW_ON_ERROR)),
                        'provider_name' => $provider['name'],
                    ]);
                } catch (IdentityProviderException $e) {
                    return self::withJson($response, ['error' => true, 'message' => $e->getMessage()]);
                }
            } else {
                try {
                    // Try to get an access token (using the authorization code grant)
                    $token = $provider['provider']->getAccessToken('authorization_code', [
                        'code' => $request->getQueryParams()['code']
                    ]);

                    $randomizer = new Randomizer(new SecureRandom());
                    $shortcode = $randomizer->getBytesFromString(
                        '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz',
                        6
                    );
                    $client = $this->container->get(Predis::class);
                    $client->set("cloud-{$cloud}-{$shortcode}", json_encode($token));
                    $client->expire("cloud-{$cloud}-{$shortcode}", 600);
                    $renderer = $this->container->get('renderer');
                    return $renderer->render($response, 'token.phtml', [
                        'shortcode' => $shortcode,
                    ]);
                } catch (IdentityProviderException $e) {
                    return self::withJson($response, ['error' => true, 'message' => $e->getMessage()]);
                }
            }
        }
    }

    /**
     * @param array<string, string> $args
     */
    public function token271(Request $request, Response $response, array $args): Response
    {
        $provider = $this->getCloudProvider($request, $args['cloud']);
        if (!isset($provider)) {
            return self::withJson($response, ['error' => true, 'message' => 'Unknown cloud provider']);
        }

        $authUrl = $provider['provider']->getAuthorizationUrl($provider['tokenParams']);
        $_SESSION['oauth2state'] = $provider['provider']->getState();
        $_SESSION['newFlow'] = "271";

        return $response
            ->withHeader('Location', $authUrl)
            ->withStatus(302);
    }


    /**
     * @param array<string, string> $args
     */
    public function shortCode(Request $request, Response $response, $args): Response
    {
        $cloud = $args['cloud'];
        $shortcode = $args['shortcode'];
        $client = $this->container->get(Predis::class);
        $token = $client->get("cloud-{$cloud}-{$shortcode}") ?? '';
        $token = json_decode($token, true);

        if (!isset($token)) {
            return self::withJson($response, ['error' => true, 'message' => 'Token not found']);
        }
        $client->del("cloud-{$cloud}-{$shortcode}");
        return self::withJson($response, ['error' => false, 'oauth' => $token]);
    }

    /**
     * @param array<string, string> $args
     */
    public function refresh(Request $request, Response $response, $args): Response
    {
        if (!$request->hasHeader('X-ScummVM-Refresh-Token')) {
            return self::withJson($response, ['error' => true, 'message' => 'Missing refresh token']);
        }

        $provider = $this->getCloudProvider($request, $args['cloud'], true);
        if (!isset($provider)) {
            return self::withJson($response, ['error' => true, 'message' => 'Unknown cloud provider']);
        }

        try {
            $token = $provider['provider']->getAccessToken('refresh_token', [
                 'refresh_token' => $request->getHeaderLine('X-ScummVM-Refresh-Token')
            ]);

            return self::withJson($response, ['error' => false, 'oauth' => $token]);
        } catch (IdentityProviderException $e) {
            return self::withJson($response, ['error' => true, 'message' => $e->getMessage()]);
        }
    }

    /**
     * @return null|array{'provider': OAuth2Provider,
     *  'name': string,
     *  'tokenParams': array<string, string|array<string>>}
     */
    public function getCloudProvider(
        Request $request,
        string $cloud,
        bool $refresh = false
    ): null|array {
        $settings = $this->container->get('settings')[$cloud] ?? null;
        if (!isset($settings)) {
            return null;
        }

        $redirect_uri = $this->routeParser->fullUrlFor(
            $request->getUri(),
            'redirect_uri',
            ['cloud' => $cloud]
        );

        $tokenParams = [];
        switch ($settings['provider'] ?? null) {
            case 'dropbox':
                $options = [
                    'clientId'          => $settings['client_id'],
                    'clientSecret'      => $settings['client_secret'],
                    'redirectUri'       => $redirect_uri,
                ];
                if ($refresh) {
                    unset($options['redirectUri']);
                };
                $provider = new DropboxProvider($options);
                $tokenParams = [ 'scope' =>
                    'account_info.read files.metadata.read files.content.write files.content.read'];

                // This parameter is set for ScummVM 2.5.0+
                if (($request->getQueryParams()['refresh_token'] ?? null) === 'true') {
                    $tokenParams['token_access_type'] = 'offline';
                }
                $name = 'Dropbox';
                break;
            case 'box':
                $provider = new BoxProvider([
                    'clientId'          => $settings['client_id'],
                    'clientSecret'      => $settings['client_secret'],
                    'redirectUri'       => $redirect_uri,
                ]);
                $name = 'Box';
                break;
            case 'gdrive':
                $provider = new GoogleProvider([
                    'clientId'          => $settings['client_id'],
                    'clientSecret'      => $settings['client_secret'],
                    'redirectUri'       => $redirect_uri,
                    'accessType'        => 'offline',
                ]);
                $tokenParams = [ 'prompt' => 'consent', 'scope' => [ 'https://www.googleapis.com/auth/drive.file' ] ];
                $name = 'Google Drive';
                break;
            case 'onedrive':
                $provider = new MicrosoftProvider([
                    'clientId'          => $settings['client_id'],
                    'clientSecret'      => $settings['client_secret'],
                    'redirectUri'       => $redirect_uri,
                ]);
                $tokenParams = [ 'scope' => [ 'Files.ReadWrite.AppFolder', 'offline_access' ] ];
                $name = 'OneDrive';
                break;
            default:
                return null;
        }

        return [ 'provider' => $provider, 'tokenParams' => $tokenParams, 'name' => $name ];
    }

    public static function withJson(Response $response, mixed $json): Response
    {
        $response->getBody()->write(json_encode($json, JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json');
    }
}

// vim: expandtab tabstop=4 shiftwidth=4 softtabstop=4
