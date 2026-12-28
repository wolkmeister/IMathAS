<?php
/*
 * Test of clearing a student's assessment exception (course/exception.php).
 * imas_exceptions also holds forum exceptions, with the forum's id in
 * assessmentid, so the same student can have an exception for assessment 5
 * and for forum 5. Clearing the first should leave the second alone.
 * Runs the page itself, on an in-memory SQLite database.
 * Run: php tests/cli/clearexception_test.php [-v]
 */

require __DIR__ . '/testlib.php';

if (!extension_loaded('pdo_sqlite')) {
    echo "Skipped: this test needs the pdo_sqlite extension\n";
    exit(0);
}

require_once IMAS_ROOT . '/includes/sanitize.php';

const TEACHER = 1;
const STUDENT = 2;
const OTHER_STUDENT = 3;

$DBH = new PDO('sqlite::memory:');
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$DBH->exec('CREATE TABLE imas_assessments (id INTEGER, courseid INTEGER)');
$DBH->exec('CREATE TABLE imas_students (id INTEGER, courseid INTEGER, userid INTEGER)');
$DBH->exec('CREATE TABLE imas_exceptions (userid INTEGER, itemtype TEXT, assessmentid INTEGER)');
$DBH->exec('INSERT INTO imas_assessments VALUES (5,1),(6,1)');
$DBH->exec('INSERT INTO imas_students VALUES (1,1,' . STUDENT . '),(2,1,' . OTHER_STUDENT . ')');
$add = $DBH->prepare('INSERT INTO imas_exceptions VALUES (?,?,?)');
// F: forum posts and replies, P: forum posts, R: forum replies
foreach (['A', 'F', 'P', 'R'] as $itemtype) {
    $add->execute([STUDENT, $itemtype, 5]);
}
$add->execute([STUDENT, 'A', 6]);
$add->execute([OTHER_STUDENT, 'A', 5]);

// exception.php includes ../init.php, which is found from the current folder.
// Run it from a folder with a blank one, since everything needed is set here
$tmp = sys_get_temp_dir() . '/imas_clearexception_' . getmypid();
mkdir($tmp . '/course', 0700, true);
mkdir($tmp . '/includes');
$stubs = ['init.php', 'includes/htmlutil.php', 'includes/parsedatetime.php'];
foreach ($stubs as $file) {
    file_put_contents("$tmp/$file", "<?php\n");
}
chdir($tmp . '/course');

$imasroot = '';
$basesiteurl = 'http://www.test.localhost';
$breadcrumbbase = '';
$_SESSION = [];
$userid = TEACHER;
$teacherid = TEACHER;
$_GET = ['cid' => '1', 'aid' => '5', 'uid' => (string) STUDENT];
$_POST = ['clear' => '1'];

// the page exits once it's done, so check the results after that
register_shutdown_function(function () use ($DBH, $tmp, $stubs) {
    $page = trim(ob_get_clean());
    chdir(IMAS_ROOT);
    foreach ($stubs as $file) {
        unlink("$tmp/$file");
    }
    rmdir("$tmp/course");
    rmdir("$tmp/includes");
    rmdir($tmp);

    $has = function (int $user, string $itemtype, int $id) use ($DBH): bool {
        $stm = $DBH->prepare('SELECT COUNT(*) FROM imas_exceptions WHERE userid=? AND itemtype=? AND assessmentid=?');
        $stm->execute([$user, $itemtype, $id]);
        return $stm->fetchColumn() > 0;
    };
    t_section('clear the exception for assessment 5');
    t_eq('page ran without a message', $page, '');
    t_ok('assessment exception is cleared', !$has(STUDENT, 'A', 5));
    t_ok('forum 5 exception is kept: posts and replies', $has(STUDENT, 'F', 5));
    t_ok('forum 5 exception is kept: posts', $has(STUDENT, 'P', 5));
    t_ok('forum 5 exception is kept: replies', $has(STUDENT, 'R', 5));
    t_ok('exception for another assessment is kept', $has(STUDENT, 'A', 6));
    t_ok("another student's exception is kept", $has(OTHER_STUDENT, 'A', 5));
    t_done();
});
ob_start();
require IMAS_ROOT . '/course/exception.php';
