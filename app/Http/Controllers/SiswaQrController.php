<?php

namespace App\Http\Controllers;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Gate;

class SiswaQrController extends Controller
{
    public function show()
    {
        return redirect()->to(route('siswa.profil') . '#kartu-qr');
        $user = auth()->user();

        Gate::authorize('lihat-qr', $user);

        $renderer = new ImageRenderer(new RendererStyle(320, 1), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($user->qrPayload());
        $svg = preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);

        $jenjang = $user->jenjang?->nama_referensi;

        return response()
            ->view('siswa.qr', [
                'svg' => $svg,
                'nama' => $user->nama_pengguna,
                'jenjang' => $jenjang,
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
