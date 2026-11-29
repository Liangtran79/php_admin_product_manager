<?php
require_once __DIR__ . '/../src/ai_service.php';

echo "Testing Ollama connection...\n";
$prompt = "Tồn hiện tại theo kho và đơn vị";
$systemPrompt = "You are a professional MySQL data assistant for an inventory warehouse system.\n" .
    "Your task is to generate ONE standard MySQL 8 SELECT query to answer the user's question.\n" .
    "STRICT RULES:\n" .
    "- Output ONLY JSON: {\"sql\": \"SELECT ...\", \"explanation\": \"Vietnamese explanation of the logic\"}\n" .
    "- Only generate SELECT queries. NO updates, inserts, deletes, drops, or comments.\n" .
    "- Always add LIMIT 200.\n" .
    "DATABASE SCHEMA:\n" . ai_retrieve_schema_context($prompt);

$res = ai_ollama_json($prompt, $systemPrompt);
var_dump($res);

$validatedSql = ai_validate_select($res['sql'] ?? '');
echo "Validated SQL: $validatedSql\n";

$data = ai_execute_read_query($validatedSql);
echo "Executed successfully! Row count: " . $data['count'] . "\n";
