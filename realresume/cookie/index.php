<?php  
$nxtcur = $_GET['nxtcur'] ?? $_COOKIE['resume_active_cookie'] ?? null;

// Generate random 7 character string  
function generateUniqueCode($length = 7) {  
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';  
    return substr(str_shuffle($characters), 0, $length);  
}  

// Agar nxtcur nahi hai to generate karo
if (empty($nxtcur)) {  
    $nxtcur = generateUniqueCode(7);  
}

// Cookie set karo
setcookie('resume_active_cookie', $nxtcur, time() + (86400 * 30), '/'); // 30 days

$params = $_GET;
$params['nxtcur'] = $nxtcur;
$queryString = http_build_query($params);
header("Location: /realresume/?" . $queryString);
exit;
?>  