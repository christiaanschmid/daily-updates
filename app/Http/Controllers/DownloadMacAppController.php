<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Starts the download of the newest Mac app straight from the home page.
 *
 * `composer desktop:release` attaches the dmg to a GitHub Release with the
 * version in its name, so this looks up the latest published release and
 * redirects to its dmg. The browser downloads the file without showing GitHub.
 */
class DownloadMacAppController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        $repo = config('services.mac_app.repo');

        return redirect()->away($this->dmgUrl($repo) ?? "https://github.com/{$repo}/releases/latest");
    }

    private function dmgUrl(string $repo): ?string
    {
        $cached = Cache::get($key = "mac-app-dmg-url:{$repo}");
        if ($cached) {
            return $cached;
        }

        try {
            $release = Http::acceptJson()->timeout(5)
                ->get("https://api.github.com/repos/{$repo}/releases/latest")
                ->throw()
                ->json();
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $url = collect($release['assets'] ?? [])
            ->first(fn (array $asset) => str_ends_with($asset['name'], '-arm64.dmg'))['browser_download_url'] ?? null;

        // Only a found file is kept, so a release still uploading is looked up again next time.
        if ($url) {
            Cache::put($key, $url, now()->addMinutes(10));
        }

        return $url;
    }
}
