<?php

declare(strict_types=1);

use Illuminate\Routing\Route;

/** Every address of the program, for the tests that go through all of them. */
const NOBODY = '0192f000-0000-7000-8000-000000000000';

/** @return list<array{Route, string}> */
function allRoutes(string $start = ''): array
{
    $found = [];

    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS', 'QUERY', 'PATCH']) as $method) {
            str_starts_with($route->uri(), $start) && $found[] = [$route, $method];
        }
    }

    return $found;
}

/** @param  array<string, string>  $ids */
function addressOf(Route $route, array $ids = []): string
{
    // A step such as "yes|no" needs one of its own words, else the address does not exist and nothing is tested.
    $any = function (string $name) use ($route): string {
        $rule = $route->wheres[$name] ?? null;

        return match (true) {
            $rule === 'w[0-9a-f]{15}' => 'w0123456789abcde',
            $rule === '[A-Z]{2}' => 'ZA',
            $rule !== null && str_starts_with($rule, '\d{4}-') => '2027-01-04',
            $rule === null, str_contains($rule, 'a-f'), str_contains($rule, '\\da-') => NOBODY,
            preg_match('~^\(?[\w-]+(\|[\w-]+)*\)?$~', $rule) === 1 => explode('|', trim($rule, '()'))[0],
            str_contains($rule, 'A-Z') || str_contains($rule, 'a-z') => 'abcdefgh',
            default => '1',
        };
    };

    return '/'.ltrim((string) preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => $ids[$m[1]] ?? $any($m[1]), $route->uri()), '/');
}

/** @return array<string, string> Which table the number in an address belongs to */
function addressTables(): array
{
    return ['starterset' => 'starter_sets', 'cellplan' => 'cell_plans', 'hospital' => 'centres', 'agent' => 'agents', 'lead' => 'leads', 'askanswer' => 'ask_answers', 'sharepost' => 'share_posts', 'agentplan' => 'agent_plans', 'partner' => 'partners', 'partnertalk' => 'partner_talks', 'partnerterm' => 'partner_terms', 'partnerpaper' => 'partner_papers', 'partnerperson' => 'partner_people', 'promise' => 'hospital_promises', 'supporttime' => 'support_times', 'starthelp' => 'start_helps', 'freeday' => 'extra_free_days', 'countryform' => 'country_forms', 'dataplace' => 'data_places', 'countrypack' => 'country_packs', 'libraryitem' => 'library_items', 'countrytest' => 'country_tests', 'countryway' => 'country_ways', 'taxchange' => 'tax_changes', 'centreway' => 'centre_ways', 'localpaper' => 'local_papers', 'startpoint' => 'start_points', 'staydraft' => 'stay_finals', 'champion' => 'ward_champions', 'wardquestion' => 'ward_questions', 'wardpilot' => 'ward_pilots', 'pilotstay' => 'stays', 'pilotchart' => 'pilot_charts', 'failplan' => 'fail_plans', 'failpractice' => 'fail_practices', 'pricefix' => 'price_fixes', 'familysay' => 'family_says', 'hospitaljob' => 'hospital_jobs', 'leavehold' => 'leave_holds', 'caresheet' => 'care_sheets', 'hourline' => 'hour_lines', 'afterrule' => 'after_rules', 'nextreport' => 'next_reports', 'nextdoor' => 'next_doors', 'sleeprule' => 'sleep_rules', 'billstay' => 'stays', 'stayitem' => 'stay_items', 'leadrule' => 'lead_rules', 'homesheet' => 'home_sheets', 'homepaper' => 'home_papers', 'homewords' => 'home_words', 'countlist' => 'theatre_count_lists', 'theatresample' => 'theatre_samples', 'theatreplace' => 'theatre_places', 'monitor' => 'monitors', 'monitorlink' => 'monitor_links', 'monitormark' => 'monitor_marks', 'arrival' => 'arrivals', 'arrivaltask' => 'arrival_tasks', 'arrivalbay' => 'arrival_bays', 'theatrecase' => 'theatre_cases', 'theatreuse' => 'theatre_uses', 'theatreform' => 'theatre_forms', 'operation' => 'operations', 'operationsheet' => 'operation_sheets', 'operationwords' => 'operation_words', 'hourform' => 'hour_forms', 'carrier' => 'ambulance_links', 'ambulance' => 'ambulance_asks', 'gate' => 'ambulance_places', 'medicinegive' => 'medicine_gives', 'roundrule' => 'medicine_round_rules', 'scandevice' => 'scan_devices', 'scanname' => 'scan_names', 'scanlabel' => 'scan_labels', 'cupboard' => 'shelf_places', 'stocktrip' => 'ward_stock_trips', 'stockuse' => 'ward_stock_uses', 'stockmove' => 'shelf_moves', 'staymedicine' => 'stay_medicines', 'medicinetalk' => 'medicine_talks', 'homemedicine' => 'home_medicines', 'medicinelist' => 'medicine_lists', 'medicinerisk' => 'medicine_risk_rules', 'dayline' => 'day_lines', 'patientneed' => 'patient_needs', 'roundquestion' => 'round_questions', 'wardscore' => 'ward_score_rules', 'wardgap' => 'ward_gaps', 'wardlate' => 'ward_lates', 'wardnumber' => 'ward_numbers', 'caseask' => 'case_asks', 'casepaper' => 'case_papers', 'casecount' => 'case_counts', 'wardcall' => 'ward_calls', 'wardtask' => 'ward_tasks', 'wardset' => 'ward_sets', 'relative' => 'family_people', 'pause' => 'visit_breaks', 'mark' => 'bed_marks', 'peek' => 'ward_openings', 'pricelist' => 'stay_lists', 'piece' => 'stay_items', 'admission' => 'admissions', 'coming' => 'stay_plans', 'sheet' => 'stay_papers', 'thing' => 'stay_things', 'ward' => 'wards', 'bed' => 'beds', 'stay' => 'stays', 'shift' => 'ward_shifts', 'duty' => 'ward_duties', 'check' => 'own_checks', 'pilot' => 'lab_trials', 'pair' => 'lab_trial_rows', 'stand' => 'result_stand_ins', 'bundle' => 'order_sets', 'say' => 'lab_says', 'patient' => 'patients', 'example' => 'code_examples', 'ask' => 'claim_asks', 'again' => 'repeat_asks', 'proof' => 'claim_papers', 'appeal' => 'claim_appeals', 'opening' => 'claim_doors', 'asking' => 'claim_questions', 'inspection' => 'inspections', 'pickup' => 'lab_pickups', 'dossier' => 'inspection_files', 'wish' => 'inspection_asks', 'defect' => 'inspection_findings', 'employer' => 'employers', 'contact' => 'employer_people', 'hand' => 'employer_workers', 'group' => 'employer_days', 'seat' => 'employer_seats', 'fitness' => 'fit_papers', 'account' => 'employer_invoices', 'repair' => 'lab_fixes', 'guide' => 'lab_methods', 'edition' => 'lab_method_versions', 'policy' => 'lab_methods', 'remit' => 'remits', 'one' => 'remit_lines', 'gone' => 'bill_let_gos', 'payplan' => 'pay_plans', 'mark' => 'quality_marks', 'risk' => 'quality_risks', 'task' => 'quality_tasks', 'list' => 'quality_lists', 'system' => 'exchange_systems', 'training' => 'trainings', 'visit' => 'visits', 'order' => 'orders', 'help' => 'help_requests', 'plan' => 'care_plans', 'talk' => 'talks', 'bill' => 'bills', 'product' => 'products', 'machine' => 'centre_machines', 'room' => 'rooms', 'member' => 'staff_members', 'person' => 'staff_members', 'place' => 'queue_places', 'drawer' => 'drawers', 'script' => 'prescriptions', 'incident' => 'incidents', 'note' => 'notes', 'buy' => 'buy_requests', 'sample' => 'lab_samples', 'image' => 'image_orders', 'file' => 'image_files', 'draft' => 'note_helps', 'work' => 'lab_works', 'phrase' => 'lab_phrases', 'sentence' => 'plain_phrases', 'follow' => 'follow_ups', 'claim' => 'claims', 'trip' => 'trips', 'codes' => 'code_lists', 'bag' => 'lab_bags', 'invoice' => 'hq_invoices', 'item' => 'shelf_items', 'stock' => 'shelf_stock', 'cost' => 'centre_costs', 'service' => 'services', 'list' => 'quality_lists', 'statement' => 'doctor_statements', 'test' => 'lab_tests', 'payment' => 'payments', 'infection' => 'infections', 'lesson' => 'lessons', 'task' => 'quality_tasks', 'way' => 'ways', 'line' => 'bank_lines', 'repeat' => 'cost_repeats', 'set' => 'vital_signs', 'treatment' => 'treatments'];
}
