<?php

namespace App\Domains\Web\Support;

/** Icon and gradient tint for a category tile, matched on its slug. */
final class CategoryStyle
{
    /** keyword in slug => [icon, tint]; first match wins. */
    private const STYLES = [
        'tech' => ['code-2', 'from-sky-500/25 to-blue-600/15'],
        'bank' => ['landmark', 'from-teal-500/25 to-cyan-600/15'],
        'account' => ['bar-chart-3', 'from-emerald-500/25 to-green-600/15'],
        'financ' => ['bar-chart-3', 'from-emerald-500/25 to-green-600/15'],
        'health' => ['stethoscope', 'from-rose-500/25 to-red-600/15'],
        'sales' => ['megaphone', 'from-orange-500/25 to-amber-600/15'],
        'marketing' => ['megaphone', 'from-orange-500/25 to-amber-600/15'],
        'customer' => ['headphones', 'from-cyan-500/25 to-teal-600/15'],
        'engineer' => ['cpu', 'from-slate-400/25 to-slate-600/15'],
        'educat' => ['graduation-cap', 'from-violet-500/25 to-purple-600/15'],
        'intern' => ['book-open', 'from-violet-500/25 to-indigo-600/15'],
        'graduate' => ['book-open', 'from-violet-500/25 to-indigo-600/15'],
        'human' => ['users', 'from-pink-500/25 to-rose-600/15'],
        'admin' => ['briefcase', 'from-cyan-500/25 to-teal-600/15'],
        'legal' => ['scale', 'from-amber-500/25 to-yellow-600/15'],
        'mining' => ['hard-hat', 'from-stone-400/25 to-stone-600/15'],
        'agri' => ['wheat', 'from-lime-500/25 to-emerald-600/15'],
        'construct' => ['hammer', 'from-yellow-500/25 to-orange-600/15'],
        'manufactur' => ['factory', 'from-slate-400/25 to-zinc-600/15'],
        'transport' => ['truck', 'from-blue-500/25 to-indigo-600/15'],
        'logistic' => ['truck', 'from-blue-500/25 to-indigo-600/15'],
        'hospitality' => ['utensils', 'from-pink-500/25 to-rose-600/15'],
        'tourism' => ['plane', 'from-pink-500/25 to-rose-600/15'],
        'ngo' => ['heart-handshake', 'from-teal-500/25 to-cyan-600/15'],
        'media' => ['palette', 'from-fuchsia-500/25 to-purple-600/15'],
        'design' => ['palette', 'from-fuchsia-500/25 to-purple-600/15'],
        'security' => ['shield', 'from-zinc-400/25 to-slate-600/15'],
        'manage' => ['crown', 'from-amber-500/25 to-orange-600/15'],
        'executive' => ['crown', 'from-amber-500/25 to-orange-600/15'],
        'retail' => ['store', 'from-fuchsia-500/25 to-pink-600/15'],
        'trade' => ['wrench', 'from-yellow-500/25 to-orange-600/15'],
        'govern' => ['landmark', 'from-indigo-500/25 to-blue-600/15'],
    ];

    /** @return array{icon: string, tint: string} */
    public static function for(string $slug): array
    {
        foreach (self::STYLES as $needle => [$icon, $tint]) {
            if (str_contains($slug, $needle)) {
                return ['icon' => $icon, 'tint' => $tint];
            }
        }

        return ['icon' => 'briefcase', 'tint' => 'from-slate-400/25 to-slate-600/15'];
    }
}
