import os
from pathlib import Path
from django.core.exceptions import ImproperlyConfigured

BASE_DIR = Path(__file__).resolve().parent.parent
ETAT = BASE_DIR.parent / ".state"
SECRET_KEY = os.environ.get("DJANGO_SECRET_KEY", "")
if not SECRET_KEY:
    raise ImproperlyConfigured("DJANGO_SECRET_KEY doit etre defini pour cet environnement V2.")
DEBUG = False
ALLOWED_HOSTS = ["127.0.0.1", "localhost", "testserver", "api"]
DJILALI_EXPORT_ROOT = os.environ.get("DJILALI_EXPORT_ROOT", "/import")
STUDIO_LOCAL = os.environ.get("DJILALI_STUDIO_LOCAL", "0") == "1"
STUDIO_KEY = os.environ.get("DJILALI_STUDIO_TOKEN", "")
INSTALLED_APPS = [
    "django.contrib.auth", "django.contrib.contenttypes", "django.contrib.sessions",
    "rest_framework", "migration_wp",
]
MIDDLEWARE = [
    "django.middleware.security.SecurityMiddleware",
    "django.contrib.sessions.middleware.SessionMiddleware",
    "django.middleware.common.CommonMiddleware",
    "django.middleware.csrf.CsrfViewMiddleware",
    "django.contrib.auth.middleware.AuthenticationMiddleware",
]
ROOT_URLCONF = "config.urls"
WSGI_APPLICATION = "config.wsgi.application"
DEFAULT_AUTO_FIELD = "django.db.models.BigAutoField"
USE_TZ = True
TIME_ZONE = "Europe/Paris"
LANGUAGE_CODE = "fr"
EMAIL_BACKEND = os.environ.get("DJANGO_EMAIL_BACKEND", "django.core.mail.backends.locmem.EmailBackend")
EMAIL_HOST = os.environ.get("EMAIL_HOST", "")
EMAIL_PORT = int(os.environ.get("EMAIL_PORT", "465"))
EMAIL_HOST_USER = os.environ.get("EMAIL_HOST_USER", "")
EMAIL_HOST_PASSWORD = os.environ.get("EMAIL_HOST_PASSWORD", "")
EMAIL_USE_SSL = os.environ.get("EMAIL_USE_SSL", "1") == "1"
EMAIL_TIMEOUT = 12
DEFAULT_FROM_EMAIL = os.environ.get("DEFAULT_FROM_EMAIL", "djilali.kadid.galerie@gmail.com")
CONTACT_DESTINATAIRE = "djilali.kadid.galerie@gmail.com"
CONTACT_RELAY_KEY = os.environ.get("DJILALI_CONTACT_TOKEN", "")
ADMIN_RELAY_KEY = os.environ.get("DJILALI_ADMIN_TOKEN", "")
WORDPRESS_AUTH_URL = os.environ.get("WORDPRESS_AUTH_URL", "")
WORDPRESS_AUTH_KEY = os.environ.get("WORDPRESS_AUTH_KEY", "")
DJILALI_UPLOAD_ROOT = os.environ.get("DJILALI_UPLOAD_ROOT", str(ETAT / "uploads"))
SESSION_COOKIE_HTTPONLY = True
SESSION_COOKIE_SAMESITE = "Strict"
CSRF_COOKIE_SAMESITE = "Strict"
SESSION_COOKIE_SECURE = os.environ.get("DJANGO_COOKIE_SECURE", "0") == "1"
CSRF_COOKIE_SECURE = SESSION_COOKIE_SECURE
SECURE_CONTENT_TYPE_NOSNIFF = True
REST_FRAMEWORK = {
    "DEFAULT_AUTHENTICATION_CLASSES": ["rest_framework.authentication.SessionAuthentication"],
    "DEFAULT_PERMISSION_CLASSES": ["rest_framework.permissions.IsAdminUser"],
    "DEFAULT_RENDERER_CLASSES": ["rest_framework.renderers.JSONRenderer"],
}
if os.environ.get("POSTGRES_HOST"):
    DATABASES = {"default": {
        "ENGINE": "django.db.backends.postgresql", "HOST": os.environ["POSTGRES_HOST"],
        "PORT": os.environ.get("POSTGRES_PORT", "5432"), "NAME": os.environ["POSTGRES_DB"],
        "USER": os.environ["POSTGRES_USER"], "PASSWORD": os.environ["POSTGRES_PASSWORD"],
    }}
else:
    # SQLite sert uniquement aux tests et aux essais locaux de l'importateur.
    ETAT.mkdir(parents=True, exist_ok=True)
    DATABASES = {"default": {"ENGINE": "django.db.backends.sqlite3", "NAME": os.environ.get("DJILALI_SQLITE_PATH", ETAT / "essai.sqlite3")}}
LOGGING = {"version": 1, "disable_existing_loggers": False,
           "handlers": {"console": {"class": "logging.StreamHandler"}},
           "loggers": {"django.request": {"handlers": ["console"], "level": "ERROR", "propagate": False}}}
