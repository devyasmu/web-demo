<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\SiteText;
use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\Request;

class SiteTextController extends Controller
{
    public function index()
    {
        return view('admin.site-texts', ['siteSetting' => SiteSetting::first()]);
    }

    public function update(Request $request)
    {
        // Browser mengirim baris baru sebagai \r\n; samakan sebelum dihitung dan dibandingkan.
        $request->merge(['texts' => array_map(
            fn ($value) => is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : $value,
            (array) $request->input('texts', [])
        )]);

        $fields = SiteText::fields();
        $rules = $names = [];
        foreach ($fields as $key => [$label, , $max]) {
            $rules["texts.$key"] = "nullable|string|max:$max";
            $names["texts.$key"] = $label;
        }
        $texts = $request->validate($rules, [], $names)['texts'] ?? [];

        // Yang kosong atau sama dengan bawaan tidak disimpan, sehingga kembali ke teks bawaan.
        $texts = array_filter($texts, fn ($value, $key) => filled($value) && $value !== $fields[$key][1], ARRAY_FILTER_USE_BOTH);
        SiteSetting::firstOrFail()->update(['texts' => $texts ?: null]);

        return redirect()->route('admin.site-texts.index')->with('success', 'Teks website berhasil disimpan.');
    }
}
