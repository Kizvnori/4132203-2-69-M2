<?php
header("Content-Type: application/json; charset=utf-8");
require "condb.php";

function respond($code, $body) {
    http_response_code($code);
    exit(json_encode($body));
}

// Accept JSON body or regular form POST
$data = json_decode(file_get_contents("php://input"), true) ?: $_POST;
$id = $_GET["id"] ?? $data["id"] ?? null;

try {
    switch ($_SERVER["REQUEST_METHOD"]) {
        case "GET": // all members, or one with ?id=
            if ($id === null) {
                $rows = $conn->query("SELECT id, name, age FROM tb_member")->fetch_all(MYSQLI_ASSOC);
                respond(200, $rows);
            }
            $stmt = $conn->prepare("SELECT id, name, age FROM tb_member WHERE id = ?");
            $stmt->bind_param("s", $id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $row ? respond(200, $row) : respond(404, ["error" => "Member not found"]);

        case "POST": // create: id, name, age, password all required
            foreach (["id", "name", "age", "password"] as $f) {
                if (!isset($data[$f]) || trim($data[$f]) === "") respond(400, ["error" => "Missing field: $f"]);
            }
            $hash = password_hash($data["password"], PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO tb_member (id, name, age, password) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $data["id"], $data["name"], $data["age"], $hash);
            $stmt->execute();
            respond(201, ["message" => "Member created", "id" => $data["id"]]);

        case "PUT": // update: id plus any of name, age, password
            if ($id === null) respond(400, ["error" => "Missing field: id"]);
            $sets = []; $vals = [];
            foreach (["name", "age", "password"] as $f) {
                if (isset($data[$f]) && trim($data[$f]) !== "") {
                    $sets[] = "$f = ?";
                    $vals[] = $f === "password" ? password_hash($data[$f], PASSWORD_DEFAULT) : $data[$f];
                }
            }
            if (!$sets) respond(400, ["error" => "Nothing to update"]);
            $vals[] = $id;
            $stmt = $conn->prepare("UPDATE tb_member SET " . implode(", ", $sets) . " WHERE id = ?");
            $stmt->bind_param(str_repeat("s", count($vals)), ...$vals);
            $stmt->execute();
            // affected_rows is 0 both for a missing id and for unchanged values, so check existence separately
            $check = $conn->prepare("SELECT 1 FROM tb_member WHERE id = ?");
            $check->bind_param("s", $id);
            $check->execute();
            $check->get_result()->num_rows
                ? respond(200, ["message" => "Member updated", "id" => $id])
                : respond(404, ["error" => "Member not found"]);

        case "DELETE": // ?id=
            if ($id === null) respond(400, ["error" => "Missing field: id"]);
            $stmt = $conn->prepare("DELETE FROM tb_member WHERE id = ?");
            $stmt->bind_param("s", $id);
            $stmt->execute();
            $stmt->affected_rows
                ? respond(200, ["message" => "Member deleted", "id" => $id])
                : respond(404, ["error" => "Member not found"]);

        default:
            respond(405, ["error" => "Method not allowed"]);
    }
} catch (mysqli_sql_exception $e) {
    respond($e->getCode() === 1062 ? 409 : 500, ["error" => $e->getMessage()]); // 1062 = duplicate key
}
