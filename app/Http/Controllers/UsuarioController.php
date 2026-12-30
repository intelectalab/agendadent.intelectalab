<?php

namespace App\Http\Controllers;

use App\Domain\Acceso\Acciones\GestionarUsuario;
use App\Domain\Acceso\Modelos\Rol;
use App\Domain\Acceso\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        // Usuario no lleva scope de empresa: el filtro es explícito.
        $usuarios = Usuario::with('roles')->where('empresa_id', $request->user()->empresa_id)
            ->orderByDesc('activo')->orderBy('nombre')->get();

        return view('usuarios.index', compact('usuarios'));
    }

    public function create()
    {
        return view('usuarios.form', ['usuario' => new Usuario(['activo' => true]), 'roles' => $this->roles(), 'profesional' => null]);
    }

    public function store(Request $request, GestionarUsuario $gestionar)
    {
        $datos = $this->validar($request);
        [$usuario, $clave] = $gestionar->crear($request->user()->empresa_id, $datos);

        return redirect()->route('usuarios.edit', $usuario)
            ->with('clave_temporal', $clave)
            ->with('exito', "Usuario creado. Entrégale su contraseña temporal a {$usuario->nombre}: deberá cambiarla al ingresar.");
    }

    public function edit(Request $request, Usuario $usuario)
    {
        $this->mismaEmpresa($request, $usuario);

        return view('usuarios.form', ['usuario' => $usuario->load('roles'), 'roles' => $this->roles(), 'profesional' => $usuario->profesional()]);
    }

    public function update(Request $request, Usuario $usuario, GestionarUsuario $gestionar)
    {
        $this->mismaEmpresa($request, $usuario);
        $gestionar->actualizar($usuario, $this->validar($request, $usuario), $request->user());

        return redirect()->route('usuarios.index')->with('exito', "Cambios guardados para {$usuario->nombre}.");
    }

    public function restablecerClave(Request $request, Usuario $usuario, GestionarUsuario $gestionar)
    {
        $this->mismaEmpresa($request, $usuario);
        $clave = $gestionar->restablecerClave($usuario);

        return redirect()->route('usuarios.edit', $usuario)->with('clave_temporal', $clave)->with('exito', 'Contraseña restablecida. Sus sesiones abiertas se cerraron.');
    }

    public function quitarSegundoFactor(Request $request, Usuario $usuario, GestionarUsuario $gestionar)
    {
        $this->mismaEmpresa($request, $usuario);
        $gestionar->quitarSegundoFactor($usuario);

        return redirect()->route('usuarios.edit', $usuario)->with('exito', 'Segundo factor desactivado. Lo configurará de nuevo en su próximo ingreso.');
    }

    private function validar(Request $request, ?Usuario $usuario = null): array
    {
        $roles = $this->roles();
        $odontologos = $roles->whereIn('codigo', ['odontologo_titular', 'odontologo_asociado'])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $esOdontologo = count(array_intersect($odontologos, (array) $request->input('roles', []))) > 0;
        $nuevoProfesional = $esOdontologo && ! $usuario?->profesional();

        $datos = $request->validate([
            'nombre' => ['required', 'max:160'],
            'correo' => $usuario ? ['prohibited'] : ['required', 'email', 'max:120', Rule::unique('usuario', 'correo')],
            'roles' => ['required', 'array'],
            'roles.*' => ['integer', Rule::in($roles->pluck('id')->all())],
            'profesional.tipo_documento' => [Rule::requiredIf($nuevoProfesional), 'nullable', 'in:DNI,CE,PASAPORTE'],
            'profesional.numero_documento' => [Rule::requiredIf($nuevoProfesional), 'nullable', 'max:20'],
            'profesional.nombres' => [Rule::requiredIf($nuevoProfesional), 'nullable', 'max:120'],
            'profesional.apellidos' => [Rule::requiredIf($nuevoProfesional), 'nullable', 'max:120'],
            'profesional.numero_colegiatura' => [Rule::requiredIf($esOdontologo), 'nullable', 'max:20'],
            'profesional.especialidad' => ['nullable', 'max:120'],
            'licencia' => ['nullable', 'in:completa,temporal'],
        ], [
            'correo.unique' => 'Ese correo ya está registrado.',
            'roles.required' => 'Asigna al menos un rol.',
            'required' => 'Este campo es obligatorio.',
            'email' => 'Ingresa un correo válido.',
        ]);

        return [
            'nombre' => $datos['nombre'],
            'correo' => $datos['correo'] ?? null,
            'roles' => array_map('intval', $datos['roles']),
            'activo' => $usuario ? $request->boolean('activo') : true,
            'profesional' => $esOdontologo ? ($datos['profesional'] ?? []) : null,
            'licencia' => $datos['licencia'] ?? 'completa',
        ];
    }

    private function roles()
    {
        return Rol::whereNull('empresa_id')->orderBy('id')->get();
    }

    private function mismaEmpresa(Request $request, Usuario $usuario): void
    {
        abort_unless($usuario->empresa_id === $request->user()->empresa_id, 404);
    }
}
