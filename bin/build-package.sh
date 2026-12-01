#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT_DIR}/build"
STAGING_DIR="$(mktemp -d "${TMPDIR:-/tmp}/colibrix-opencart-build.XXXXXX")"

cleanup() {
  rm -rf "${STAGING_DIR}"
}
trap cleanup EXIT

VERSION="$(git -C "${ROOT_DIR}" show HEAD:oc4/install.json | sed -n 's/^[[:space:]]*"version":[[:space:]]*"\([^"]*\)".*$/\1/p' | head -n 1)"

if [[ -z "${VERSION}" ]]; then
  printf 'The version field is missing in oc4/install.json\n' >&2
  exit 1
fi

ARCHIVE_PATH="${BUILD_DIR}/colibrix_gateway-oc41-${VERSION}.ocmod.zip"

git -C "${ROOT_DIR}" archive --format=tar HEAD oc4 system | tar -x -C "${STAGING_DIR}"
mv "${STAGING_DIR}/oc4/"* "${STAGING_DIR}/"
rmdir "${STAGING_DIR}/oc4"

REQUIRED_PATHS=(
  "install.json"
  "admin/controller/payment/colibrix_gateway.php"
  "admin/language/en-gb/payment/colibrix_gateway.php"
  "admin/view/template/payment/colibrix_gateway.twig"
  "catalog/controller/payment/colibrix_gateway.php"
  "catalog/model/payment/colibrix_gateway.php"
  "system/library/colibrix_gateway/credentials.php"
  "system/library/colibrix_gateway/catalog_controller.php"
)

for path in "${REQUIRED_PATHS[@]}"; do
  if [[ ! -f "${STAGING_DIR}/${path}" ]]; then
    printf 'Required extension file is missing: %s\n' "${path}" >&2
    exit 1
  fi
done

find "${STAGING_DIR}" -exec touch -t 202001010000.00 {} +

mkdir -p "${BUILD_DIR}"
rm -f "${ARCHIVE_PATH}"
(
  cd "${STAGING_DIR}"
  COPYFILE_DISABLE=1 zip -X -q -r "${ARCHIVE_PATH}" .
)

printf 'Built %s\n' "${ARCHIVE_PATH}"
