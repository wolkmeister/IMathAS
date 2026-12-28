<?php
/*
 * Tests of the questions and seeds picked for each attempt on a by-assessment
 * (quiz-style) assessment: AssessRecord::buildNewAssessVersion and
 * AssessInfo::assignQuestionsAndSeeds. A repeat attempt should use questions
 * and seeds the student hasn't had yet, as long as there are some left.
 * Run: php tests/cli/repeatattempts_test.php [-v]
 */

require __DIR__ . '/testlib.php';

chdir(IMAS_ROOT . '/assess2');
$imasroot = '';
$staticroot = '';
$basesiteurl = 'http://www.test.localhost';
$CFG = ['GEN' => ['noFileBrowser' => 1]];
$_SESSION = ['userprefs' => ['graphdisp' => 1, 'drawentry' => 1], 'secsalt' => 'x', 'mathdisp' => 1, 'graphdisp' => 1];
$userid = 1;
$cid = 0;
$assessver = 2;
require_once IMAS_ROOT . '/includes/sanitize.php';
require_once IMAS_ROOT . '/assess2/AssessInfo.php';
require_once IMAS_ROOT . '/assess2/AssessRecord.php';

// a notice or warning while picking questions is a failure too
set_error_handler(function ($no, $msg, $file, $line) {
    if (error_reporting() & $no) {
        t_failed('PHP warning', $msg . ' at ' . basename($file) . ':' . $line);
    }
    return true;
});

// nothing here uses the database
class NoDbPDO extends PDO
{
    public function __construct() {}
}

const AID = 500;
const SAME_SEED = 2; // All items same random seed
const SAME_VERSION = 4; // All students same version of questions
const SHUFFLE = 1;

/** A "select $n from group" entry for itemorder */
function pool(int $n, array $qids, bool $replace = false): array
{
    return ['type' => 'pool', 'n' => $n, 'replace' => $replace, 'qids' => $qids];
}

/** An AssessRecord with its first attempt, for a student on assessment AID */
function student(array $itemorder, int $shuffle = 0, array $fixedseeds = [], bool $practice = false): AssessRecord
{
    $questions = [];
    foreach ($itemorder as $item) {
        foreach (is_array($item) ? $item['qids'] : [$item] as $qid) {
            $questions[$qid] = ['withdrawn' => 0, 'points_possible' => 1, 'fixedseeds' => $fixedseeds[$qid] ?? null];
        }
    }
    $info = (new ReflectionClass('AssessInfo'))->newInstanceWithoutConstructor();
    (new ReflectionProperty('AssessInfo', 'curAid'))->setValue($info, AID);
    (new ReflectionProperty('AssessInfo', 'questionData'))->setValue($info, $questions);
    (new ReflectionProperty('AssessInfo', 'assessData'))->setValue($info, ['id' => AID, 'shuffle' => $shuffle,
        'itemorder' => $itemorder, 'timelimit' => 0, 'displaymethod' => 'skip', 'submitby' => 'by_assessment']);

    $record = new AssessRecord(new NoDbPDO(), $info, $practice);
    (new ReflectionProperty('AssessRecord', 'assessRecord'))->setValue($record, ['status' => 0, 'status2' => 0,
        'starttime' => 0, 'scoreddata' => '', 'practicedata' => '']);
    $record->buildAssessData(true);
    return $record;
}

/** The questions of each attempt, each as [question id, seed] */
function attempts(AssessRecord $record): array
{
    $data = (new ReflectionProperty('AssessRecord', 'data'))->getValue($record);
    return array_map(function ($ver) {
        return array_map(function ($q) {
            return [$q['question_versions'][0]['qid'], $q['question_versions'][0]['seed']];
        }, $ver['questions']);
    }, $data['assess_versions']);
}

/** The first $n attempts of a student, given the arguments for student() */
function take(int $n, array $assessment): array
{
    $record = student(...$assessment);
    for ($i = 1; $i < $n; $i++) {
        $record->buildNewAssessVersion(true);
    }
    return attempts($record);
}

/** Just the question ids, or just the seeds, of all the attempts */
function qids(array $attempts): array
{
    return array_column(array_merge(...$attempts), 0);
}
function seeds(array $attempts): array
{
    return array_column(array_merge(...$attempts), 1);
}

/** How many times an attempt has the same question and seed as an earlier one */
function repeats(array $attempts): int
{
    $count = 0;
    $seen = [];
    foreach ($attempts as $attempt) {
        $versions = array_unique(array_map('json_encode', $attempt));
        $count += count(array_intersect($versions, $seen));
        $seen = array_merge($seen, $versions);
    }
    return $count;
}

srand(1); // so a failure can be repeated
$runs = 200;

t_section('question pools');
$again = 0;
$late = 0;
for ($i = 0; $i < $runs; $i++) {
    $got = qids(take(4, [[pool(2, [1, 2, 3, 4, 5, 6, 7, 8])]]));
    $again += count($got) - count(array_unique($got));
    // 2 of 5: after two attempts one is left, and it should be in the third
    $got = qids(take(3, [[pool(2, [1, 2, 3, 4, 5])]]));
    $late += 5 - count(array_unique($got));
}
t_eq('2 of 8: no question repeats in 4 attempts', $again, 0);
t_eq('2 of 5: all are used by the 3rd attempt', $late, 0);
t_eq('question outside the pool is in every attempt', array_count_values(qids(take(3, [[9, pool(1, [1, 2, 3])]])))[9], 3);

t_section('all students same version');
$got = take(4, [[1, 2, 3], SAME_VERSION]);
t_eq('first attempt', $got[0], [[1, 500], [2, 501], [3, 502]]);
// questions 1 and 2 could be copies of the same one, so all seeds should differ
t_eq('4 attempts of 3 questions use 12 seeds', count(array_unique(seeds($got))), 12);
t_eq('another student gets the same ones', take(4, [[1, 2, 3], SAME_VERSION]), $got);
$group = [[1, pool(2, [2, 3, 4, 5, 6, 7])], SAME_VERSION | SHUFFLE];
$got = take(6, $group);
t_eq('pool, shuffled: another student gets the same ones', take(6, $group), $got);
t_eq('pool, shuffled: 3 attempts use the whole pool', count(array_unique(qids(array_slice($got, 0, 3)))), 7);
t_eq('pool, shuffled: no question repeats a seed', repeats($got), 0);
$got = take(4, [[pool(3, [1, 2], true)], SAME_VERSION]);
t_eq('pool with replacement: no question repeats a seed', repeats($got), 0);
t_eq('pool with replacement: different seeds within an attempt',
    array_map(function ($a) { return count(array_unique(array_map('json_encode', $a))); }, $got), [3, 3, 3, 3]);

t_section('all items same seed');
$got = take(4, [[1, 2, 3], SAME_SEED]);
t_eq('one seed for each attempt', array_map(function ($a) { return count(array_unique(array_column($a, 1))); }, $got), [1, 1, 1, 1]);
t_eq('a new one each time', count(array_unique(seeds($got))), 4);
$got = take(4, [[1, 2], SAME_SEED | SAME_VERSION]);
t_eq('with same version for all: first attempt', $got[0], [[1, 500], [2, 500]]);
t_eq('with same version for all: a new one each time', count(array_unique(seeds($got))), 4);

t_section('restricted seed list');
$list = [1 => [11, 12, 13]];
$used = 0;
$last = 0;
for ($i = 0; $i < $runs; $i++) {
    $got = seeds(take(5, [[1], 0, $list]));
    $used += count(array_unique(array_slice($got, 0, 3)));
    $last += ($got[3] == $got[2]) + ($got[4] == $got[3]);
}
t_eq('each seed is used once before any repeats', $used, 3 * $runs);
t_eq('then never the same twice in a row', $last, 0);
t_eq('only one seed', seeds(take(3, [[1], 0, [1 => [11]]])), [11, 11, 11]);
t_eq('all students same version: goes through the list', seeds(take(5, [[1], SAME_VERSION, $list])), [11, 12, 13, 11, 12]);
$got = [];
for ($i = 0; $i < $runs; $i++) {
    // only 13 and 14 are on both lists
    $got[] = implode(',', array_unique(seeds(take(2, [[1, 2], SAME_SEED, [1 => [11, 12, 13, 14], 2 => [13, 14, 15]]]))));
}
$got = array_unique($got);
sort($got);
t_eq('all items same seed: seeds all the lists have', $got, ['13,14', '14,13']);
$again = 0;
for ($i = 0; $i < $runs; $i++) {
    $again += repeats(take(3, [[pool(1, [1, 2])], 0, [1 => [11, 12], 2 => [11, 12]]]));
}
t_eq('in a pool: a question that comes up again has a new seed', $again, 0);

t_section('after an attempt is deleted');
foreach (['same version' => SAME_VERSION, 'same version, same seed' => SAME_VERSION | SAME_SEED] as $label => $shuffle) {
    $record = student([1, 2], $shuffle);
    $record->buildNewAssessVersion(true);
    $prop = new ReflectionProperty('AssessRecord', 'data');
    $data = $prop->getValue($record);
    array_splice($data['assess_versions'], 0, 1); // as gbClearAttempts does
    $prop->setValue($record, $data);
    $record->buildNewAssessVersion(true);
    t_eq("$label: the next is still a new one", repeats(attempts($record)), 0);
}

t_section('practice');
$first = attempts(student([1, 2], SAME_VERSION))[0];
$practice = attempts(student([1, 2], SAME_VERSION, [], true))[0];
t_eq('practice version', $practice, [[1, 600], [2, 601]]);
t_eq('different from the first attempt', repeats([$first, $practice]), 0);

t_done();
