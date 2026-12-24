FROM node:20-alpine

WORKDIR /app

# Install simple dependencies (express for basic HTTP server)
COPY package.json package-lock.json ./
RUN npm install --production express

# Copy only the server script
COPY server.js .

EXPOSE 3000
CMD ["node", "server.js"]