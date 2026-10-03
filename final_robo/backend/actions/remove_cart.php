<?php session_start();require_once '../helpers/auth.php';$id=(int)($_GET['id']??0);unset($_SESSION['cart'][$id]);flash('success','Item removed from cart.');header('Location: ../../cart.php');exit;
