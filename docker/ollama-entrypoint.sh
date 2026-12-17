#!/bin/sh
set -e

ollama serve &
pid=$!

echo "Waiting for Ollama server..."
until ollama list > /dev/null 2>&1; do
    sleep 1
done

for model in nomic-embed-text llama3.1:8b; do
    if ! ollama list | awk '{print $1}' | grep -qx "$model"; then
        echo "Pulling $model..."
        ollama pull "$model"
    fi
done

wait $pid
