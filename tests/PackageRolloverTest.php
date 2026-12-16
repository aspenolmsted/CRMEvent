<?php

define('sugarEntry', true);
require_once __DIR__ . '/../modules/ev_Packages/CRMEventPackageRollover.php';

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$a1 = CRMEventPackageRollover::seatKey(' A1 ', 'Orchestra');
check($a1 === CRMEventPackageRollover::seatKey('a1', 'orchestra'), 'Seat keys should ignore case and padding');

$target = [
    $a1 => ['id' => 's1', 'name' => 'A1', 'seat_status' => 'Available'],
    CRMEventPackageRollover::seatKey('A2', 'Orchestra') => ['id' => 's2', 'name' => 'A2', 'seat_status' => 'Sold'],
];
$result = CRMEventPackageRollover::mapSeats([$a1, CRMEventPackageRollover::seatKey('A2', 'Orchestra'), CRMEventPackageRollover::seatKey('B1', 'Balcony')], $target);
check(array_column($result['seats'], 'id') === ['s1'], 'Only available matching seats should map');
check(count($result['missing']) === 2 && $result['missing'][0] === 'A2', 'Taken and absent seats should be reported');

echo "PackageRolloverTest passed\n";
