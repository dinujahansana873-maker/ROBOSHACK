<?php
// Backward-compatible logout URL. Redirect to the central endpoint.
header('Location: ../../logout.php');
exit;
