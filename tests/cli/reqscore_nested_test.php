<?php
/*
 * Tests of prerequisites with groups inside groups, like
 * "Quiz 1 and (Quiz 2 or Quiz 3)", in includes/reqscorefuncs.php.
 * No database needed: the scores come from a stand-in for $DBH.
 * Run: php tests/cli/reqscore_nested_test.php [-v]
 */

require __DIR__ . '/testlib.php';
require_once IMAS_ROOT . '/includes/sanitize.php';
require_once IMAS_ROOT . '/includes/reqscorefuncs.php';

// a notice or warning is a failure too
set_error_handler(function ($no, $msg, $file, $line) {
    if (error_reporting() & $no) {
        t_failed('PHP warning', $msg . ' at ' . basename($file) . ':' . $line);
    }
    return true;
});

/** Answers the score lookup in reqScoreGetData, for assessments worth 10 points */
class ScoresDBH
{
    public $scores = []; // assessment id => score
    private $found = [];

    public function prepare($query)
    {
        return $this;
    }
    public function execute($params)
    {
        $this->found = [];
        foreach (array_slice($params, 1) as $aid) { // after the user id
            if (is_int($aid)) {
                $this->found[] = ['id' => $aid, 'name' => "Quiz $aid", 'ptsposs' => 10, 'score' => $this->scores[$aid] ?? null];
            }
        }
    }
    public function fetch($mode)
    {
        return array_shift($this->found) ?? false;
    }
}

$DBH = new ScoresDBH();
$cid = 1;
$userid = 2;

/** meetsReqScore for a student with 100% on these quizzes, and no score on others */
function meets(array $json, array $passed, bool $getstring = false)
{
    global $DBH;
    $GLOBALS['reqScoreData'] = []; // it keeps scores it has looked up
    $DBH->scores = array_fill_keys($passed, 10);
    return meetsReqScore($json, $getstring);
}

/** 50% on a quiz */
function quiz(int $aid): array
{
    return [$aid, 50, 1];
}

$or = ['&', [quiz(1), ['|', [quiz(2), quiz(3)]]]]; // 1 and (2 or 3)
$and = ['|', [quiz(1), ['&', [quiz(2), quiz(3)]]]]; // 1 or (2 and 3)
$first = ['&', [['|', [quiz(1), quiz(2)]], ['|', [quiz(3), quiz(4)]]]]; // (1 or 2) and (3 or 4)
$deep = ['&', [quiz(1), ['|', [quiz(2), ['&', [quiz(3), quiz(4)]]]]]]; // 1 and (2 or (3 and 4))

t_section('assessments to look up');
t_eq('one', extractReqScoreAids(quiz(1)), [1]);
t_eq('1 and 2', extractReqScoreAids(['&', [quiz(1), quiz(2)]]), [1, 2]);
t_eq('1 or 2', extractReqScoreAids(['|', [quiz(1), quiz(2)]]), [1, 2]);
t_eq('1 and (2 or 3)', extractReqScoreAids($or), [1, 2, 3]);
t_eq('1 or (2 and 3)', extractReqScoreAids($and), [1, 2, 3]);
t_eq('(1 or 2) and (3 or 4)', extractReqScoreAids($first), [1, 2, 3, 4]);
t_eq('1 and (2 or (3 and 4))', extractReqScoreAids($deep), [1, 2, 3, 4]);

t_section('who gets in');
t_eq('1 and 2: passed both', meets(['&', [quiz(1), quiz(2)]], [1, 2]), true);
t_eq('1 and 2: passed one', meets(['&', [quiz(1), quiz(2)]], [1]), false);
t_eq('1 and (2 or 3): passed 1 and 3', meets($or, [1, 3]), true);
t_eq('1 and (2 or 3): passed 1', meets($or, [1]), false);
t_eq('1 and (2 or 3): passed 2 and 3', meets($or, [2, 3]), false);
t_eq('1 or (2 and 3): passed 2 and 3', meets($and, [2, 3]), true);
t_eq('1 or (2 and 3): passed 1', meets($and, [1]), true);
t_eq('1 or (2 and 3): passed 2', meets($and, [2]), false);
t_eq('(1 or 2) and (3 or 4): passed 2 and 3', meets($first, [2, 3]), true);
t_eq('(1 or 2) and (3 or 4): passed 1 and 2', meets($first, [1, 2]), false);
t_eq('1 and (2 or (3 and 4)): passed 1, 3 and 4', meets($deep, [1, 3, 4]), true);
t_eq('1 and (2 or (3 and 4)): passed 1 and 3', meets($deep, [1, 3]), false);

t_section('what the student is told');
t_eq('1 and (2 or 3)', meets($or, [1], true), [false, '50% on Quiz 1 and (50% on Quiz 2 or 50% on Quiz 3)']);

t_done();
