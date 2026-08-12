# syntax=docker/dockerfile:1.7

FROM postgres:17.10-bookworm@sha256:17b6c778de50f4bb9a878c36e736110fbcd9b7020377d6fdfdf20f7c0347e40a
COPY docker/postgres/init/10-school-roles.sh /docker-entrypoint-initdb.d/10-school-roles.sh
