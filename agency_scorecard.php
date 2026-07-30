<?php
/**
 * GooseDock — Agency Scorecard
 * --------------------------------------------------------------
 * Computes a 0-100 trust score for an agency based on the
 * declared profile fields. Used in:
 *   • profile/agency.php (public score badge for clients)
 *   • agency/edit_profile.php (live "improve your score" panel)
 *   • Future: agency tier filters in browse_agencies.php
 *
 * Scoring matrix (locked in product spec — do not change without
 * updating the public copy in policies & UI):
 *
 *   1. Manpower Deployed       — max 25
 *   2. Annual Turnover         — max 20
 *   3. States Served           — max 15
 *   4. Training Centre         — max 10
 *   5. Govt Experience         — max 10
 *   6. MSME / Udyam            — max 10
 *   7. ISO Certification       — max 10
 *   ──────────────────────────────────
 *   TOTAL                      — max 100
 */
declare(strict_types=1);

if (!function_exists('agencyScorecard')) :

/**
 * Compute the breakdown + total + tier for an agency.
 *
 * @param array $a  Row from the `agencies` table (associative)
 * @return array{
 *   total:int,
 *   max:int,
 *   pct:int,
 *   tier:array{label:string,color:string,bg:string,icon:string,blurb:string},
 *   breakdown:array<int,array{label:string,max:int,value:int,detail:string,icon:string,filled:bool}>
 * }
 */
function agencyScorecard(array $a): array
{
    /* 1. Manpower Deployed (25) */
    $manpower = (string)($a['manpower_bucket'] ?? '');
    [$mScore, $mDetail] = match ($manpower) {
        '0-500'      => [10, '0–500 guards'],
        '500-2000'   => [18, '500–2,000 guards'],
        '2000-5000'  => [22, '2,000–5,000 guards'],
        '5000+'      => [25, '5,000+ guards'],
        default      => [ 0, 'Not declared'],
    };

    /* 2. Annual Turnover (20) */
    $turnover = (string)($a['turnover_bucket'] ?? '');
    [$tScore, $tDetail] = match ($turnover) {
        '0-10cr'      => [ 8,  '₹0–10 Cr'],
        '10cr-100cr'  => [14,  '₹10–100 Cr'],
        '100cr-500cr' => [18,  '₹100–500 Cr'],
        '500cr+'      => [20,  '₹500 Cr+'],
        default       => [ 0,  'Not declared'],
    };

    /* 3. States You Serve (15) */
    $statesRaw = (string)($a['states_served_list'] ?? '');
    $statesArr = array_filter(array_map('trim', explode(',', $statesRaw)));
    $stateCount = count($statesArr);
    if      ($stateCount <= 0)  { $sScore = 0;  $sDetail = 'No states declared'; }
    elseif  ($stateCount <= 2)  { $sScore = 5;  $sDetail = "{$stateCount} state" . ($stateCount > 1 ? 's' : ''); }
    elseif  ($stateCount <= 5)  { $sScore = 10; $sDetail = "{$stateCount} states"; }
    elseif  ($stateCount <= 10) { $sScore = 13; $sDetail = "{$stateCount} states"; }
    else                        { $sScore = 15; $sDetail = "{$stateCount} states (10+)"; }

    /* 4. Training Centre (10) */
    $hasTC = (int)($a['has_training_center'] ?? 0) === 1;
    $tcScore  = $hasTC ? 10 : 0;
    $tcDetail = $hasTC ? 'In-house centre' : 'No training centre';

    /* 5. Government Experience (10) */
    $hasGovt   = (int)($a['has_govt_experience'] ?? 0) === 1;
    $govScore  = $hasGovt ? 10 : 0;
    $govDetail = $hasGovt ? 'Govt / PSU contracts handled' : 'No govt experience';

    /* 6. MSME / Udyam (10) */
    $hasMsme   = (int)($a['has_msme_certificate'] ?? 0) === 1;
    $msmeScore = $hasMsme ? 10 : 0;
    $msmeDetail= $hasMsme ? 'MSME / Udyam registered' : 'Not registered';

    /* 7. ISO Certification (10) */
    $hasIso   = (int)($a['iso_certified'] ?? 0) === 1;
    $isoScore = $hasIso ? 10 : 0;
    $isoDetail= $hasIso ? 'ISO certified' : 'No ISO certification';

    $total = $mScore + $tScore + $sScore + $tcScore + $govScore + $msmeScore + $isoScore;
    $max   = 100;
    $pct   = (int)round(($total / $max) * 100);

    /* Tier */
    if      ($total >= 85) $tier = ['label'=>'Premium Agency',  'color'=>'#2c6a54','bg'=>'rgba(44,106,84,.10)', 'icon'=>'⭐','blurb'=>'Top-tier verified credentials'];
    elseif  ($total >= 70) $tier = ['label'=>'Strong Performer','color'=>'#3a8e72','bg'=>'rgba(58,142,114,.10)','icon'=>'⭐','blurb'=>'Established agency with strong credentials'];
    elseif  ($total >= 50) $tier = ['label'=>'Average',         'color'=>'#c0654a','bg'=>'rgba(192,101,74,.10)','icon'=>'⭐','blurb'=>'Mid-tier — basic credentials present'];
    else                   $tier = ['label'=>'Needs Evaluation','color'=>'#9c4a4a','bg'=>'rgba(156,74,74,.10)', 'icon'=>'⚠️','blurb'=>'Limited credentials declared'];

    $breakdown = [
        ['label'=>'Manpower Deployed', 'max'=>25,'value'=>$mScore,   'detail'=>$mDetail,   'icon'=>'users',         'filled'=>$mScore>0],
        ['label'=>'Annual Turnover',   'max'=>20,'value'=>$tScore,   'detail'=>$tDetail,   'icon'=>'indian-rupee',  'filled'=>$tScore>0],
        ['label'=>'States Served',     'max'=>15,'value'=>$sScore,   'detail'=>$sDetail,   'icon'=>'map',           'filled'=>$sScore>0],
        ['label'=>'Training Centre',   'max'=>10,'value'=>$tcScore,  'detail'=>$tcDetail,  'icon'=>'graduation-cap','filled'=>$hasTC],
        ['label'=>'Govt Experience',   'max'=>10,'value'=>$govScore, 'detail'=>$govDetail, 'icon'=>'landmark',      'filled'=>$hasGovt],
        ['label'=>'MSME / Udyam',      'max'=>10,'value'=>$msmeScore,'detail'=>$msmeDetail,'icon'=>'badge-check',   'filled'=>$hasMsme],
        ['label'=>'ISO Certification', 'max'=>10,'value'=>$isoScore, 'detail'=>$isoDetail, 'icon'=>'award',         'filled'=>$hasIso],
    ];

    return compact('total','max','pct','tier','breakdown');
}

endif;
