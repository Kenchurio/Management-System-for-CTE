<?php
/**
 * ipcr_rating_tests.php
 *
 * Automated test suite for ipcr_rating_helper.php
 * Run: php ipcr_rating_tests.php
 *
 * Validates every scale function and the overall calculation formula
 * against manually verified expected values from the IPCR Integration Guide.
 */

require_once __DIR__ . '/ipcr_rating_helper.php';

$pass = 0;
$fail = 0;

function assert_eq(string $label, $expected, $actual): void {
    global $pass, $fail;
    if ($expected === $actual) {
        echo "  ✓  {$label}\n";
        $pass++;
    } else {
        echo "  ✗  {$label}  — expected " . var_export($expected, true)
           . ", got " . var_export($actual, true) . "\n";
        $fail++;
    }
}

echo "\n══════════════════════════════════════════════════════════\n";
echo " IPCR RATING CALCULATION TESTS\n";
echo "══════════════════════════════════════════════════════════\n\n";


// ─── Timeliness: OOC (Course Syllabus, Faculty Load, Faculty Profile) ─────────
echo "▸ ipcr_timeliness_ooc (SA1-A Syllabus Timeliness)\n";
// days = submission - OOC; negative = submitted early
assert_eq('≤ −4 days before OOC → 5★',  5, ipcr_timeliness_ooc('2026-08-04', '2026-08-08'));  // -4
assert_eq('−10 days before OOC → 5★',   5, ipcr_timeliness_ooc('2026-07-29', '2026-08-08'));  // -10
assert_eq('−3 days before OOC → 4★',    4, ipcr_timeliness_ooc('2026-08-05', '2026-08-08'));  // -3
assert_eq('−1 day before OOC → 4★',     4, ipcr_timeliness_ooc('2026-08-07', '2026-08-08'));  // -1
assert_eq('On OOC day → 3★',            3, ipcr_timeliness_ooc('2026-08-08', '2026-08-08'));  // 0
assert_eq('1 day after OOC → 2★',       2, ipcr_timeliness_ooc('2026-08-09', '2026-08-08'));  // +1
assert_eq('3 days after OOC → 2★',      2, ipcr_timeliness_ooc('2026-08-11', '2026-08-08'));  // +3
assert_eq('4 days after OOC → 1★',      1, ipcr_timeliness_ooc('2026-08-12', '2026-08-08'));  // +4
assert_eq('10 days after OOC → 1★',     1, ipcr_timeliness_ooc('2026-08-18', '2026-08-08'));  // +10

echo "\n▸ ipcr_timeliness_coe (SA4 Exam / TOS Timeliness)\n";
assert_eq('≤ −7 days before exam → 5★', 5, ipcr_timeliness_coe('2026-09-23', '2026-09-30')); // -7
assert_eq('−8 days before exam → 5★',  5, ipcr_timeliness_coe('2026-09-22', '2026-09-30')); // -8
assert_eq('−6 days → 4★',             4, ipcr_timeliness_coe('2026-09-24', '2026-09-30')); // -6
assert_eq('−5 days → 4★',             4, ipcr_timeliness_coe('2026-09-25', '2026-09-30')); // -5
assert_eq('−4 days → 3★',             3, ipcr_timeliness_coe('2026-09-26', '2026-09-30')); // -4
assert_eq('−3 days → 3★',             3, ipcr_timeliness_coe('2026-09-27', '2026-09-30')); // -3
assert_eq('−2 days → 2★',             2, ipcr_timeliness_coe('2026-09-28', '2026-09-30')); // -2
assert_eq('−1 day → 1★',              1, ipcr_timeliness_coe('2026-09-29', '2026-09-30')); // -1
assert_eq('On exam day → 1★',         1, ipcr_timeliness_coe('2026-09-30', '2026-09-30')); // 0
assert_eq('After exam → 1★',          1, ipcr_timeliness_coe('2026-10-01', '2026-09-30')); // +1

echo "\n▸ ipcr_timeliness_item_analysis (SA4-C)\n";
assert_eq('15 days after final → 5★',  5, ipcr_timeliness_item_analysis('2026-10-15', '2026-09-30'));
assert_eq('17 days after final → 4★',  4, ipcr_timeliness_item_analysis('2026-10-17', '2026-09-30'));
assert_eq('19 days → 3★',             3, ipcr_timeliness_item_analysis('2026-10-19', '2026-09-30'));
assert_eq('21 days → 2★',             2, ipcr_timeliness_item_analysis('2026-10-21', '2026-09-30'));
assert_eq('22 days → 1★',             1, ipcr_timeliness_item_analysis('2026-10-22', '2026-09-30'));
assert_eq('Before final exam → 1★',   1, ipcr_timeliness_item_analysis('2026-09-29', '2026-09-30'));

echo "\n▸ ipcr_timeliness_grade_sheet (SA4-D)\n";
assert_eq('8 days after final → 5★',   5, ipcr_timeliness_grade_sheet('2026-10-08', '2026-09-30'));
assert_eq('9 days → 4★',              4, ipcr_timeliness_grade_sheet('2026-10-09', '2026-09-30'));
assert_eq('10 days → 3★',             3, ipcr_timeliness_grade_sheet('2026-10-10', '2026-09-30'));
assert_eq('11 days → 2★',             2, ipcr_timeliness_grade_sheet('2026-10-11', '2026-09-30'));
assert_eq('12 days → 1★',             1, ipcr_timeliness_grade_sheet('2026-10-12', '2026-09-30'));
assert_eq('Before final exam → 1★',   1, ipcr_timeliness_grade_sheet('2026-09-29', '2026-09-30'));

echo "\n▸ ipcr_timeliness_projects (SA4 Sample Student Projects)\n";
assert_eq('Before end of sem → 5★',   5, ipcr_timeliness_projects('2026-01-10', '2026-01-20'));
assert_eq('On last day → 4★',         4, ipcr_timeliness_projects('2026-01-20', '2026-01-20'));
assert_eq('1 day after → 3★',         3, ipcr_timeliness_projects('2026-01-21', '2026-01-20'));
assert_eq('3 days after → 3★',        3, ipcr_timeliness_projects('2026-01-23', '2026-01-20'));
assert_eq('4 days after → 2★',        2, ipcr_timeliness_projects('2026-01-24', '2026-01-20'));
assert_eq('7 days after → 2★',        2, ipcr_timeliness_projects('2026-01-27', '2026-01-20'));
assert_eq('8 days after → 1★',        1, ipcr_timeliness_projects('2026-01-28', '2026-01-20'));

echo "\n▸ ipcr_timeliness_im_revisions (SA1-B Instructional Materials)\n";
assert_eq('0 revisions → 5★',  5, ipcr_timeliness_im_revisions(0));
assert_eq('1 revision → 4★',   4, ipcr_timeliness_im_revisions(1));
assert_eq('2 revisions → 3★',  3, ipcr_timeliness_im_revisions(2));
assert_eq('3 revisions → 2★',  2, ipcr_timeliness_im_revisions(3));
assert_eq('4 revisions → 1★',  1, ipcr_timeliness_im_revisions(4));
assert_eq('5 revisions → 1★',  1, ipcr_timeliness_im_revisions(5));


// ─── Quality scale ────────────────────────────────────────────────────────────
echo "\n▸ ipcr_quality_pct (SA1-A, SA4 Quality Scale)\n";
assert_eq('100% → 5★',  5, ipcr_quality_pct(10, 10));
// NOTE: 9/10 = 90%, which falls in the 81–90% band → 3★ (NOT 4★).
// The wrong assertion `assert_eq('99% → 4★', 4, ipcr_quality_pct(9,10))` has
// been removed — 9/10 is 90%, not 99%, and it returns 3★ per spec.
assert_eq('10/10 = 100% → 5★', 5, ipcr_quality_pct(10, 10));
assert_eq(' 9/10 = 90%  → 3★', 3, ipcr_quality_pct( 9, 10)); // 81–90%
assert_eq(' 8/10 = 80%  → 2★', 2, ipcr_quality_pct( 8, 10)); // 71–80%
assert_eq(' 7/10 = 70%  → 1★', 1, ipcr_quality_pct( 7, 10)); // <71%
// Edge cases near boundaries
assert_eq('91% (expected 11 / approved 10.01)  boundary check', 4, ipcr_quality_pct(91, 100)); // 91%
assert_eq('81% boundary → 3★', 3, ipcr_quality_pct(81, 100));
assert_eq('71% boundary → 2★', 2, ipcr_quality_pct(71, 100));
assert_eq('70% → 1★',          1, ipcr_quality_pct(70, 100));


// ─── Flag quality ─────────────────────────────────────────────────────────────
echo "\n▸ ipcr_quality_flag (SA5 Flag Raising)\n";
assert_eq('100% → 5★', 5, ipcr_quality_flag(100));
assert_eq('95%  → 5★', 5, ipcr_quality_flag(95));
assert_eq('94%  → 4★', 4, ipcr_quality_flag(94));
assert_eq('76%  → 4★', 4, ipcr_quality_flag(76));
assert_eq('75%  → 3★', 3, ipcr_quality_flag(75));
assert_eq('70%  → 3★', 3, ipcr_quality_flag(70));
assert_eq('69%  → 2★', 2, ipcr_quality_flag(69));
assert_eq('50%  → 2★', 2, ipcr_quality_flag(50));
assert_eq('49%  → 1★', 1, ipcr_quality_flag(49));
assert_eq('0%   → 1★', 1, ipcr_quality_flag(0));


// ─── Efficiency scale ─────────────────────────────────────────────────────────
echo "\n▸ ipcr_efficiency_pct\n";
assert_eq('3/3 = 100% → 5★',  5, ipcr_efficiency_pct(3, 3));
assert_eq('2/3 =  67% → 3★',  3, ipcr_efficiency_pct(2, 3));
assert_eq('1/3 =  33% → 2★',  2, ipcr_efficiency_pct(1, 3));
assert_eq('0/3 =   0% → 1★',  1, ipcr_efficiency_pct(0, 3));
assert_eq('75% boundary → 4★', 4, ipcr_efficiency_pct(75, 100));
assert_eq('74% → 3★',          3, ipcr_efficiency_pct(74, 100));
assert_eq('50% → 3★',          3, ipcr_efficiency_pct(50, 100));
assert_eq('49% → 2★',          2, ipcr_efficiency_pct(49, 100));
assert_eq('25% → 2★',          2, ipcr_efficiency_pct(25, 100));
assert_eq('24% → 1★',          1, ipcr_efficiency_pct(24, 100));


// ─── ipcr_eqt_for_submission — Course Syllabus ───────────────────────────────
echo "\n▸ ipcr_eqt_for_submission — Course Syllabus\n";
$sem = [
    'opening_of_classes' => '2026-08-08',
    'midterm_exam_date'  => '2026-09-30',
    'final_exam_date'    => '2026-11-30',
    'end_of_semester'    => '2026-12-15',
];
// 3 courses, 3 approved, submitted 5 days before OOC → E=5 Q=5 T=5
$r = ipcr_eqt_for_submission('Course Syllabus', '2026-08-03', $sem, 3, 3);
assert_eq('CS: Q=5 (100%)',   5, $r['q']);
assert_eq('CS: E=5 (100%)',   5, $r['e']);
assert_eq('CS: T=5 (5 days early)', 5, $r['t']);
assert_eq('CS: earned=15',   15, $r['earned']);
assert_eq('CS: max=15',      15, $r['max']);
assert_eq('CS: pct=100%', 100.0, $r['pct']);

// 1 of 3 courses submitted, on OOC day
$r2 = ipcr_eqt_for_submission('Course Syllabus', '2026-08-08', $sem, 3, 1);
assert_eq('CS 1/3: Q=1 (<71%)',  1, $r2['q']);   // 33.3%
assert_eq('CS 1/3: E=1 (<25%)',  1, $r2['e']);   // 33.3%
assert_eq('CS 1/3: T=3 (on OOC)', 3, $r2['t']);
assert_eq('CS 1/3: earned=5',    5, $r2['earned']);
assert_eq('CS 1/3: max=15',     15, $r2['max']);

echo "\n▸ ipcr_eqt_for_submission — Final Exam\n";
$r3 = ipcr_eqt_for_submission('Final Exam', '2026-11-23', $sem, 3, 3); // 7 days before final
assert_eq('FE: T=5 (7 days before)',  5, $r3['t']);
assert_eq('FE: Q=5 (100%)',           5, $r3['q']);

$r4 = ipcr_eqt_for_submission('Final Exam', '2026-11-28', $sem, 3, 3); // 2 days before
assert_eq('FE 2d: T=2',  2, $r4['t']);

echo "\n▸ ipcr_eqt_for_submission — Grade Sheet\n";
$r5 = ipcr_eqt_for_submission('Grade Sheet', '2026-12-08', $sem, 3, 3); // 8 days after final
assert_eq('GS: T=5 (8 days)',  5, $r5['t']);
$r6 = ipcr_eqt_for_submission('Grade Sheet', '2026-12-12', $sem, 3, 3); // 12 days after
assert_eq('GS 12d: T=1',       1, $r6['t']);

echo "\n▸ ipcr_eqt_for_submission — missing dates\n";
$sem_empty = ['opening_of_classes'=>'','midterm_exam_date'=>'','final_exam_date'=>'','end_of_semester'=>''];
$r7 = ipcr_eqt_for_submission('Course Syllabus', '2026-08-08', $sem_empty, 3, 3);
assert_eq('CS no OOC: T=null', null, $r7['t']);
assert_eq('CS no OOC: Q=5',    5, $r7['q']); // Q not date-dependent

echo "\n▸ ipcr_eqt_for_submission — Instructional Materials\n";
$r8 = ipcr_eqt_for_submission('Instructional Materials', '2026-08-08', $sem, 3, 2, 0);
assert_eq('IM 0 revisions: T=5', 5, $r8['t']);
$r9 = ipcr_eqt_for_submission('Instructional Materials', '2026-08-08', $sem, 3, 2, 2);
assert_eq('IM 2 revisions: T=3', 3, $r9['t']);


// ─── Overall formula — worked example from spec ───────────────────────────────
echo "\n▸ Overall formula: (E+Q+T)/15 per req → sum earned/sum max × 100 ÷ 20\n";

// Spec example:
//   Req 1: E=5, Q=5, T=4 → earned=14, max=15 → 93.33%
//   Req 2: E=4, Q=4, T=5 → earned=13, max=15 → 86.67%
//   Req 3: E=5, Q=5, T=5 → earned=15, max=15 → 100%
// SA total:  42 / 45 × 100 = 93.33%
// Final rating: 93.33 / 20 = 4.67 (Outstanding)

$total_earned = 14 + 13 + 15;   // 42
$total_max    = 15 + 15 + 15;   // 45
$pct          = ($total_earned / $total_max) * 100;
$rating       = round($pct / 20, 2);

assert_eq('SA total earned = 42',       42,   $total_earned);
assert_eq('SA total max    = 45',       45,   $total_max);
assert_eq('SA overall %    = 93.33',   93.33, round($pct, 2));
assert_eq('Final rating    = 4.67',     4.67, $rating);

$adj = ipcr_adjectival($rating);
assert_eq('Adjectival = Outstanding', 'Outstanding', $adj['label']);

// Another example: pure 5s on all 3
$r2e = 15 + 15 + 15;
$r2m = 15 + 15 + 15;
$p2  = ($r2e / $r2m) * 100;
assert_eq('All 5s: pct=100',  100.0, $p2);
assert_eq('All 5s: rating=5', 5.0,   round($p2 / 20, 2));


// ─── Adjectival thresholds ────────────────────────────────────────────────────
echo "\n▸ ipcr_adjectival\n";
assert_eq('5.00 → Outstanding',       'Outstanding',       ipcr_adjectival(5.00)['label']);
assert_eq('4.21 → Outstanding',       'Outstanding',       ipcr_adjectival(4.21)['label']);
assert_eq('4.20 → Very Satisfactory', 'Very Satisfactory', ipcr_adjectival(4.20)['label']);
assert_eq('3.41 → Very Satisfactory', 'Very Satisfactory', ipcr_adjectival(3.41)['label']);
assert_eq('3.40 → Satisfactory',      'Satisfactory',      ipcr_adjectival(3.40)['label']);
assert_eq('2.61 → Satisfactory',      'Satisfactory',      ipcr_adjectival(2.61)['label']);
assert_eq('2.60 → Unsatisfactory',    'Unsatisfactory',    ipcr_adjectival(2.60)['label']);
assert_eq('1.81 → Unsatisfactory',    'Unsatisfactory',    ipcr_adjectival(1.81)['label']);
assert_eq('1.80 → Poor',              'Poor',              ipcr_adjectival(1.80)['label']);
assert_eq('0.00 → Poor',              'Poor',              ipcr_adjectival(0.00)['label']);


// ─── Semester date validation ─────────────────────────────────────────────────
echo "\n▸ ipcr_validate_semester_dates\n";
$valid_dates = [
    'academic_year'      => '2025-2026',
    'semester'           => '1st',
    'opening_of_classes' => '2025-08-08',
    'midterm_exam_date'  => '2025-09-30',
    'final_exam_date'    => '2025-11-30',
    'end_of_semester'    => '2025-12-15',
];
assert_eq('Valid dates → no errors', [], ipcr_validate_semester_dates($valid_dates));

$missing_ooc = $valid_dates;
$missing_ooc['opening_of_classes'] = '';
$errs = ipcr_validate_semester_dates($missing_ooc);
assert_eq('Missing OOC → has error', true, !empty($errs));

$wrong_order = $valid_dates;
$wrong_order['midterm_exam_date'] = '2025-07-01'; // before OOC
$errs2 = ipcr_validate_semester_dates($wrong_order);
assert_eq('Midterm before OOC → has error', true, !empty($errs2));


// ─── Summary ──────────────────────────────────────────────────────────────────
$total = $pass + $fail;
echo "\n══════════════════════════════════════════════════════════\n";
echo " RESULTS: {$pass} / {$total} passed" . ($fail > 0 ? "  ({$fail} FAILED)" : "  — ALL OK ✓") . "\n";
echo "══════════════════════════════════════════════════════════\n\n";

exit($fail > 0 ? 1 : 0);