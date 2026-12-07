<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\DashboardModel;
use CodeIgniter\HTTP\ResponseInterface;

final class Dashboard extends BaseController
{
    public function index(): ResponseInterface
    {
        $data = (new DashboardModel())->summary();
        $data['admin'] = session()->get('user')['tipo_usuario'] === 'Administrador';

        return $this->response->setJSON([
            'success' => true,
            'message' => 'Dashboard consultado.',
            'data' => $data,
            'errors' => [],
        ]);
    }
}
