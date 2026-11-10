FROM node:18

WORKDIR /usr/src/app

# Instalar dependencias del sistema (OpenSSL para Prisma MySQL)
RUN apk add --no-cache openssl

# Instalar dependencias primero (capas de caché)
COPY package*.json ./

# Instalar todas las dependencias (incluye mysql2 y prisma)
RUN npm install

# Copiar el resto del código
COPY prisma ./prisma
COPY . .

# Generar cliente Prisma y correr migraciones
RUN npx prisma generate && npx prisma migrate deploy

# Exponer el puerto del backend
EXPOSE 3000

# Comando de desarrollo con nodemon
CMD ["npm", "run", "dev"]