<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;

class AdminClientController extends Controller
{
    /**
     * Directorio corporativo de clientes y empresas vinculadas.
     */
    public function index()
    {
        if (!in_array(auth()->user()->role, ['superadmin', 'admin'])) {
            abort(403);
        }

        $clientes = User::where('role', 'cliente')->orderBy('created_at', 'desc')->get();

        return view('admin.clientes', compact('clientes'));
    }
}
