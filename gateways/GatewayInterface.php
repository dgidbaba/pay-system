<?php

interface GatewayInterface
{
    public function name(): string;

    /**
     * @param array{amount:int,transaction_id:string,name:string,email:string,phone?:string,callback_url:string,redirect_url:string} $data
     * @return array{
     *   ok:bool,
     *   mode?:string, // redirect | account_details
     *   payment_url?:string,
     *   account_details?:array,
     *   gateway_reference?:string,
     *   message?:string,
     *   raw?:mixed
     * }
     */
    public function initiate(array $data): array;

    /**
     * @return array{ok:bool,status:string,gateway_reference?:string,message?:string,raw?:mixed}
     * status: success|failed|pending|unknown
     */
    public function verify(string $transactionId): array;

    /**
     * Parse webhook / callback payload.
     * @return array{ok:bool,transaction_id?:string,status?:string,gateway_reference?:string,message?:string}
     */
    public function handleWebhook(string $rawBody, array $headers = []): array;

    /**
     * Human-readable callback / webhook endpoints for admin listing.
     * @return array<int,array{label:string,url:string,method:string,notes?:string}>
     */
    public function callbackEndpoints(string $baseUrl): array;
}
