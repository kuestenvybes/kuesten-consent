/* SPDX-License-Identifier: GPL-2.0-or-later */
#ifdef HAVE_CONFIG_H
#include "config.h"
#endif
#include "php.h"
#include "Zend/zend_observer.h"

#if PHP_VERSION_ID < 80200
#error "kvc_curl requires PHP 8.2 or newer"
#endif

ZEND_BEGIN_MODULE_GLOBALS(kvc_curl)
    bool enabled;
    bool busy;
ZEND_END_MODULE_GLOBALS(kvc_curl)
ZEND_DECLARE_MODULE_GLOBALS(kvc_curl)
#define KVC_G(v) ZEND_MODULE_GLOBALS_ACCESSOR(kvc_curl, v)

static PHP_RINIT_FUNCTION(kvc_curl)
{
#if defined(ZTS) && defined(COMPILE_DL_KVC_CURL)
    ZEND_TSRMLS_CACHE_UPDATE();
#endif
    KVC_G(enabled) = false;
    KVC_G(busy) = false;
    return SUCCESS;
}

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_enable, 0, 0, _IS_BOOL, 0)
ZEND_END_ARG_INFO()

PHP_FUNCTION(kvc_curl_enable)
{
    ZEND_PARSE_PARAMETERS_NONE();
    KVC_G(enabled) = true;
    RETURN_TRUE;
}

static const zend_function_entry kvc_functions[] = {
    PHP_FE(kvc_curl_enable, arginfo_enable)
    PHP_FE_END
};

static void kvc_end(zend_execute_data *frame, zval *result)
{
    if (!KVC_G(enabled) || KVC_G(busy) || EG(exception) || !result || !ZEND_CALL_NUM_ARGS(frame)) {
        return;
    }
    zval *handle = ZEND_CALL_ARG(frame, 1);
    if (zend_string_equals_literal_ci(frame->func->common.function_name, "curl_multi_info_read")) {
        if (Z_TYPE_P(result) != IS_ARRAY) {
            return;
        }
        handle = zend_hash_str_find(Z_ARRVAL_P(result), ZEND_STRL("handle"));
    }
    if (!handle || Z_TYPE_P(handle) != IS_OBJECT ||
        !zend_string_equals_literal(Z_OBJCE_P(handle)->name, "CurlHandle")) {
        return;
    }
    zend_function *callback = zend_hash_str_find_ptr(EG(function_table),
        ZEND_STRL("kueste\\consent\\capture_native_curl"));
    if (!callback) {
        return;
    }
    KVC_G(busy) = true;
    zval retval;
    ZVAL_UNDEF(&retval);
    zend_call_known_function(callback, NULL, NULL, &retval, 1, handle, NULL);
    zval_ptr_dtor(&retval);
    KVC_G(busy) = false;
}

static zend_observer_fcall_handlers kvc_observer(zend_execute_data *frame)
{
    zend_function *func = frame->func;
    if (func->type == ZEND_INTERNAL_FUNCTION && !func->common.scope && func->common.function_name &&
        (zend_string_equals_literal_ci(func->common.function_name, "curl_exec") ||
         zend_string_equals_literal_ci(func->common.function_name, "curl_multi_info_read"))) {
        return (zend_observer_fcall_handlers){NULL, kvc_end};
    }
    return (zend_observer_fcall_handlers){NULL, NULL};
}

static PHP_MINIT_FUNCTION(kvc_curl)
{
    zend_observer_fcall_register(kvc_observer);
    return SUCCESS;
}

zend_module_entry kvc_curl_module_entry = {
    STANDARD_MODULE_HEADER,
    "kvc_curl", kvc_functions,
    PHP_MINIT(kvc_curl), NULL,
    PHP_RINIT(kvc_curl), NULL, NULL,
    "0.6.0", STANDARD_MODULE_PROPERTIES
};

#ifdef COMPILE_DL_KVC_CURL
#ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
#endif
ZEND_GET_MODULE(kvc_curl)
#endif
