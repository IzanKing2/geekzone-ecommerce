<?php

namespace App\Http\Controllers\Api;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenApi\Attributes as OA;

class AdminOrderController extends Controller
{
    public const STATUSES = ['pendiente', 'procesando', 'enviado', 'entregado', 'cancelado'];

    /** Estados finales: una vez alcanzados el pedido ya no puede cambiar. */
    private const FINAL = ['entregado', 'cancelado'];

    #[OA\Get(
        path: "/api/admin/pedidos",
        summary: "Listar todos los pedidos (Administrador)",
        description: "Devuelve los pedidos de todos los clientes, paginados. Filtro opcional por estado. Requiere token JWT con rol de administrador.",
        tags: ["Pedidos (Administrador)"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(name: "status", in: "query", required: false, schema: new OA\Schema(type: "string", enum: self::STATUSES)),
            new OA\Parameter(name: "per_page", in: "query", required: false, schema: new OA\Schema(type: "integer", default: 15)),
        ]
    )]
    #[OA\Response(response: 200, description: "Pedidos obtenidos correctamente")]
    #[OA\Response(response: 401, description: "No autorizado. Token inválido o no existe")]
    #[OA\Response(response: 403, description: "No tienes permisos de administrador")]
    public function index(Request $request)
    {
        $query = Order::with(['user:id,name,surname,email', 'details.product:id,name'])
            ->orderByDesc('created_at');

        if ($request->filled('status') && in_array($request->status, self::STATUSES, true)) {
            $query->where('status', $request->status);
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return $this->successResponse($query->paginate($perPage));
    }

    #[OA\Put(
        path: "/api/admin/pedidos/{id}/estado",
        summary: "Cambiar el estado de un pedido (Administrador)",
        description: "Cambia el estado de un pedido. Los pedidos entregados o cancelados no pueden modificarse. Al cancelar, el stock se devuelve. Requiere token JWT con rol de administrador.",
        tags: ["Pedidos (Administrador)"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ["status"],
            properties: [new OA\Property(property: "status", type: "string", enum: self::STATUSES, example: "enviado")]
        )
    )]
    #[OA\Response(response: 200, description: "Estado actualizado correctamente")]
    #[OA\Response(response: 404, description: "Pedido no encontrado")]
    #[OA\Response(response: 409, description: "El pedido está en un estado final")]
    #[OA\Response(response: 422, description: "Estado inválido")]
    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:' . implode(',', self::STATUSES),
        ], [
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'Estado no válido. Valores: ' . implode(', ', self::STATUSES) . '.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        try {
            $result = DB::transaction(function () use ($request, $id) {
                $order = Order::with('details')->lockForUpdate()->find($id);

                if (!$order) {
                    return [404, 'Pedido no encontrado.', null];
                }

                if (in_array($order->status, self::FINAL, true)) {
                    return [409, "El pedido está {$order->status} y ya no puede modificarse.", null];
                }

                // Al cancelar se devuelve el stock reservado al crear el pedido.
                if ($request->status === 'cancelado') {
                    foreach ($order->details as $detail) {
                        Product::where('id', $detail->product_id)->increment('stock', $detail->quantity);
                    }
                }

                $order->status = $request->status;
                $order->save();

                return [200, 'Estado del pedido actualizado.', $order->load('user:id,name,email')];
            });

            [$status, $message, $order] = $result;

            return $status === 200
                ? $this->successResponse(['order' => $order], $message)
                : $this->errorResponse($message, $status);
        } catch (\Exception $e) {
            return $this->errorResponse('Error al actualizar el pedido.', 500, ['exception' => [$e->getMessage()]]);
        }
    }
}
