<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Semua filter dan formulir di aplikasi ini memakai isian tunggal (teks).
 * Isian berbentuk array (mis. ?status[]=a atau unique_code[]=x) yang
 * dikirim secara manual dibuang agar tidak memicu galat 500; validasi
 * kemudian memperlakukannya sebagai isian kosong. Berkas unggahan tidak
 * terpengaruh karena disimpan di $request->files.
 */
class DropArrayQueryParameters
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach ([$request->query, $request->request] as $bag) {
            foreach ($bag->all() as $key => $value) {
                if (is_array($value)) {
                    $bag->remove($key);
                }
            }
        }

        return $next($request);
    }
}
