<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Admin\RegistroSecciones;
use App\Services\Admin\Secciones\AuditoriaSeccion;
use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\Archivos;
use App\Services\Compartido\IdentidadService;
use App\Services\Informes\InformesService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AdminController extends Controller
{
    public function index(
        Request $request,
        IdentidadService $identidad,
        RegistroSecciones $registro,
        string $section = 'dashboard',
    ): Response|RedirectResponse {
        $actor = $identidad->actor($request);
        if ($actor === null) {
            return Inertia::render('Restaurant/Auth', ['register' => false, 'staff' => true]);
        }

        abort_unless($actor->esPersonal() && $actor->permisos !== [], 403);

        $seccion = $registro->buscar($section);
        abort_if($seccion === null, 404);

        if (! $registro->autorizado($seccion, $actor)) {
            if ($section === 'dashboard' && ! $request->route('section')) {
                $primera = $registro->primeraPermitida($actor);
                if ($primera !== null) {
                    return redirect('/admin/seccion/'.$primera->clave());
                }
            }

            abort(403);
        }

        return Inertia::render('Restaurant/Admin', [
            'section' => $seccion->clave(),
            'title' => $seccion->titulo(),
            'module' => $seccion->clave(),
            'data' => fn (): array => $seccion->datos($request, $actor),
            'navigation' => fn (): array => $registro->menu($actor),
            'catalog' => fn (): ?array => $this->catalogoSiCorresponde($seccion->clave(), $actor),
        ]);
    }

    public function tools(IdentidadService $identidad, RegistroSecciones $registro): Response
    {
        $actor = $identidad->actor();
        abort_unless($actor !== null && $actor->esPersonal() && $actor->permisos !== [], 403);

        return Inertia::render('Restaurant/Admin', [
            'section' => 'herramientas',
            'title' => 'Herramientas',
            'data' => [],
            'navigation' => $registro->menu($actor),
        ]);
    }

    public function action(
        Request $request,
        IdentidadService $identidad,
        RegistroSecciones $registro,
        string $module,
    ): RedirectResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->esPersonal(), 403);

        $accion = (string) $request->input('action', '');
        $claveSeccion = $this->resolverClaveSeccion($module, $accion, $registro);
        abort_if($claveSeccion === null, 404);

        $seccion = $registro->buscar($claveSeccion);
        abort_if($seccion === null, 404);
        abort_unless($registro->autorizado($seccion, $actor), 403);

        try {
            $resultado = $seccion->ejecutar($accion, $request->all(), $actor);
        } catch (HttpExceptionInterface $excepcion) {
            if (in_array($excepcion->getStatusCode(), [400, 409, 422, 503], true)) {
                $mensaje = trim($excepcion->getMessage()) !== ''
                    ? $excepcion->getMessage()
                    : 'La operación no se pudo aplicar en el estado actual del registro.';

                throw ValidationException::withMessages(['status' => $mensaje]);
            }

            throw $excepcion;
        }

        return back()->with('success', (string) ($resultado['message'] ?? 'Cambios guardados correctamente.'));
    }

    public function exportarReportes(
        Request $request,
        IdentidadService $identidad,
        InformesService $informes,
    ): HttpResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->esPersonal() && $actor->puede(Permiso::ReporteVer), 403);

        $tipoEntrada = strtolower(trim((string) $request->query('tipo', 'diario')));
        $tipo = preg_replace('/[^a-z0-9_-]/', '', $tipoEntrada) ?: 'diario';
        $csv = $informes->exportarCsv($actor, $request->query(), $tipo);
        $nombre = 'desego-reporte-'.$tipo.'-'.now('America/Lima')->format('Ymd-His').'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
        ]);
    }

    public function exportarAuditoria(
        Request $request,
        IdentidadService $identidad,
        AuditoriaSeccion $auditoria,
    ): HttpResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->esPersonal() && $actor->puede(Permiso::AuditoriaVer), 403);

        $csv = $auditoria->exportarCsv($request, $actor);
        $nombre = 'desego-auditoria-'.now('America/Lima')->format('Ymd-His').'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
        ]);
    }

    public function uploadImage(Request $request, Archivos $archivos, IdentidadService $identidad): JsonResponse
    {
        $actor = $identidad->actor($request);
        abort_unless(
            $actor !== null && $actor->esPersonal() && (
                $actor->esAdministrador()
                || $actor->puede(Permiso::CatalogoAdministrar)
                || $actor->puede(Permiso::ConfiguracionAdministrar)
            ),
            403,
        );

        $file = $request->file('image') ?? $request->file('file');
        abort_unless($file !== null, 422, 'Debes enviar un archivo de imagen válido.');
        $request->validate([
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $url = $archivos->guardarImagen($file, 'products', ['jpg', 'jpeg', 'png', 'webp'], 4096);

        return response()->json(['ok' => true, 'url' => $url]);
    }

    private function resolverClaveSeccion(string $modulo, string $accion, RegistroSecciones $registro): ?string
    {
        if ($registro->buscar($modulo) !== null) {
            return $modulo;
        }

        if ($modulo === 'operations') {
            return str_starts_with($accion, 'kitchen') ? 'cocina' : 'delivery';
        }

        return match ($modulo) {
            'catalog' => str_starts_with($accion, 'category.')
                ? 'categorias'
                : (str_starts_with($accion, 'allergen.') ? 'alergenos' : 'carta'),
            'orders' => 'pedidos',
            'customers' => 'clientes',
            'promotions' => 'promociones',
            'cash' => 'caja',
            'reservations' => 'reservas',
            'users' => 'usuarios',
            'workforce' => 'equipo',
            'admin-tools' => 'configuracion',
            default => null,
        };
    }

    /**
     * @return ?array<string, mixed>
     */
    private function catalogoSiCorresponde(string $claveSeccion, Actor $actor): ?array
    {
        if (! in_array($claveSeccion, ['pedidos', 'carta', 'promociones', 'salon'], true)) {
            return null;
        }
        if (! $actor->puede(Permiso::CatalogoVer) && ! $actor->puede(Permiso::CatalogoAdministrar) && ! $actor->puede(Permiso::PedidoCrear)) {
            return null;
        }

        return app(CatalogoService::class)->catalogoPublico('web');
    }
}
