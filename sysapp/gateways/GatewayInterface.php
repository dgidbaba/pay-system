<?php

interface GatewayInterface
{
    public function name(): string;

    /**
     * @param array{amount:int,transaction_id:string,name:string,email:string,phone?:string,callback_url:string,redirect_url:string} $data
     * @return array{ok:bool,payment_url?:string,gateway_reference?:string,message?:string,raw?:mixed}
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
}
