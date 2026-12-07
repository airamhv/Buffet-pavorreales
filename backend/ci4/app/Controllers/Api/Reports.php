<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\ReportModel;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;

final class Reports extends BaseController
{
    public function index(string $type): ResponseInterface
    {
        $allowed = ['ventas', 'pedidos', 'productos', 'clientes', 'inventario', 'movimientos', 'compras', 'pagos', 'reservaciones'];
        if (! in_array($type, $allowed, true)) {
            return $this->result(false, 'Tipo de reporte no válido.', null, 404);
        }
        if (in_array($type, ['compras', 'movimientos'], true) && session()->get('user')['tipo_usuario'] !== 'Administrador') {
            return $this->result(false, 'No tienes permisos para consultar este reporte.', null, 403);
        }
        $from = trim((string) ($this->request->getGet('desde') ?? '')) ?: '2000-01-01';
        $to = trim((string) ($this->request->getGet('hasta') ?? '')) ?: '2099-12-31';
        foreach ([$from, $to] as $date) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                return $this->result(false, 'La fecha indicada no es válida.', null, 422);
            }
        }
        if ($from > $to) {
            return $this->result(false, 'La fecha inicial no puede ser posterior a la final.', null, 422);
        }
        $categoryInput = $this->request->getGet('categoria');
        $category = null;
        if ($categoryInput !== null && $categoryInput !== '') {
            $category = filter_var($categoryInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($category === false) {
                return $this->result(false, 'La categoría indicada no es válida.', null, 422);
            }
        }
        $data = (new ReportModel())->generate(
            $type, $from, $to, trim((string) ($this->request->getGet('estado') ?? '')),
            $category, trim((string) ($this->request->getGet('metodo_pago') ?? ''))
        );
        return $this->result(true, 'Reporte generado.', $data);
    }

    private function result(bool $success, string $message, ?array $data, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON([
            'success' => $success, 'message' => $message, 'data' => $data, 'errors' => [],
        ]);
    }
}
