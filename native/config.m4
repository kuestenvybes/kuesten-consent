PHP_ARG_ENABLE([kvc_curl], [whether to enable the KVC cURL observer],
  [AS_HELP_STRING([--enable-kvc-curl], [Enable Woo/WordPress cURL observation])], [no])

if test "$PHP_KVC_CURL" != "no"; then
  PHP_NEW_EXTENSION([kvc_curl], [kvc_curl.c], [$ext_shared])
fi
