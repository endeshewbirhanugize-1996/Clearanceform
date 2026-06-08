<?php
session_start();
if(isset($_POST["submit"])){
    $_SESSION["name1"]=$_POST["user"];
    $_SESSION["pass1"]=$_POST["pass"];
    echo   $_SESSION["name1"]."<br>";
     echo   $_SESSION["pass1"]."<br>";
     header('location:bor.php');
}
else{
    echo "please enter the number";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body><form action="" method="post">
    <input type="text" name="user">
      <input type="password" name="pass">
      <input type="submit" name="submit" value="submit">
    </form>
</body>
</html>