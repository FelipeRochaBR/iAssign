<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| iFrações — configuração de JWT para a API REST (api/v1/*).
| PRODUÇÃO: defina a variável de ambiente JWT_SECRET (ex.: via Apache
| "SetEnv JWT_SECRET <valor>" no vhost, ou no ambiente do processo PHP-FPM)
| com um valor gerado por bin2hex(random_bytes(32)). O literal abaixo é
| só um fallback de desenvolvimento — qualquer pessoa com acesso a este
| repositório consegue forjar tokens (inclusive de admin) enquanto ele
| continuar em uso.
*/
$config['jwt_secret']              = ifr_env_required('JWT_SECRET');
$config['jwt_algo']                = 'HS256';
$config['jwt_issuer']              = 'ifracoes-api';
$config['jwt_access_ttl']          = 3600;        // 1 hora
$config['jwt_refresh_ttl']         = 30 * 24 * 3600; // 30 dias
