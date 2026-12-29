FROM mcr.microsoft.com/playwright:v1.65.2-noble
WORKDIR /app
COPY package*.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY tests/browser tests/browser
COPY engine/tests/fixtures/baseline.json engine/tests/fixtures/baseline.json
CMD ["npm", "run", "test:browser"]
