FROM public.ecr.aws/lambda/nodejs:22

WORKDIR /var/task

COPY package.json package-lock.json* ./
RUN npm install --no-audit --no-fund --legacy-peer-deps
COPY scripts ./scripts
COPY tailwind.config.js ./tailwind.config.js
COPY resources/js ./resources/js

CMD ["scripts/construtor-compile-handler.handler"]

