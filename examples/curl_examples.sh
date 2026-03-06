#!/usr/bin/env bash
#
# Examples of calling custom REST API methods via cURL.
# Replace YOUR_DOMAIN and YOUR_WEBHOOK_TOKEN with real values.
#
# Webhook URL format:
#   https://YOUR_DOMAIN/rest/USER_ID/WEBHOOK_TOKEN/

BASE_URL="https://YOUR_DOMAIN/rest/1/YOUR_WEBHOOK_TOKEN"

# ──────────────────────────────────────
#  Simple inline methods (from init.php)
# ──────────────────────────────────────

echo "=== mycompany.hello ==="
curl -s "$BASE_URL/mycompany.hello?name=Oleg" | python3 -m json.tool

echo "=== mycompany.time ==="
curl -s "$BASE_URL/mycompany.time" | python3 -m json.tool

# ──────────────────────────────────────
#  CRUD methods (from module)
# ──────────────────────────────────────

echo "=== custom.entity.add ==="
curl -s -X POST "$BASE_URL/custom.entity.add" \
  -H "Content-Type: application/json" \
  -d '{
    "fields": {
      "NAME": "Test Entity",
      "CODE": "test-entity",
      "ACTIVE": "Y",
      "SORT": "100"
    }
  }' | python3 -m json.tool

echo "=== custom.entity.list ==="
curl -s "$BASE_URL/custom.entity.list" \
  -G \
  --data-urlencode 'filter[ACTIVE]=Y' \
  --data-urlencode 'order[SORT]=ASC' \
  --data-urlencode 'limit=10' | python3 -m json.tool

echo "=== custom.entity.get ==="
curl -s "$BASE_URL/custom.entity.get?id=1" | python3 -m json.tool

echo "=== custom.entity.update ==="
curl -s -X POST "$BASE_URL/custom.entity.update" \
  -H "Content-Type: application/json" \
  -d '{
    "id": 1,
    "fields": {
      "NAME": "Updated Entity",
      "SORT": "200"
    }
  }' | python3 -m json.tool

echo "=== custom.entity.delete ==="
curl -s -X POST "$BASE_URL/custom.entity.delete" \
  -H "Content-Type: application/json" \
  -d '{"id": 1}' | python3 -m json.tool

echo "=== custom.entity.count ==="
curl -s "$BASE_URL/custom.entity.count?filter[ACTIVE]=Y" | python3 -m json.tool

echo "=== custom.admin.stats (admin only) ==="
curl -s "$BASE_URL/custom.admin.stats" | python3 -m json.tool
