FROM python:3.12-slim
RUN useradd --uid 10001 --create-home connector
COPY connector.py /app/connector.py
USER 10001:10001
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
CMD ["python","/app/connector.py"]
