<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Security\Exceptions\SecurityException;

final class ApiCsrf extends CSRF
{
    public function before(RequestInterface $request, $arguments = null)
    {
        try {
            return parent::before($request, $arguments);
        } catch (SecurityException $exception) {
            if ($exception->getCode() !== 403) {
                throw $exception;
            }

            return service('response')->setStatusCode(403)->setJSON([
                'success' => false,
                'message' => 'El token de seguridad no es válido o ha expirado.',
                'data' => null,
                'errors' => [],
            ]);
        }
    }
}
